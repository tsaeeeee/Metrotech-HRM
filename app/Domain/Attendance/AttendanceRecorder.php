<?php

namespace App\Domain\Attendance;

use App\Models\AttendanceSession;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\ShiftAssignment;
use App\Models\Team;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AttendanceRecorder
{
    /**
     * All authoritative timestamps come from server UTC clock, not phone time.
     * One punch of each type per shift, protected by DB unique constraints.
     */
    public function record(Employee $employee, ShiftAssignment $candidate, string $type, array $gps,
        ?UploadedFile $selfie, AttendanceEvidence $evidence, ?string $proof = null): AttendanceSession
    {
        // Private photo created first; failure or DB rollback cleans it up.
        $path = $sha = null;

        $attempt = null;
        try {
            if ($proof === null) {
                if (!$selfie) $this->reject('selfie', 'Camera evidence is required.');
                [$path, $sha] = $evidence->store($selfie);
            }

            return DB::transaction(function () use ($employee, $candidate, $type, $gps, $path, $sha, $proof, &$attempt): AttendanceSession {
                $person = Employee::query()->lockForUpdate()->findOrFail($employee->id);
                if ($employee->user_id !== $person->user_id || FacePilot::active($person) !== ($proof !== null)) {
                    $this->reject('face', 'Your attendance method changed. Refresh My Attendance.');
                }
                $shift = ShiftAssignment::query()->with('worksite')
                    ->lockForUpdate()->findOrFail($candidate->id);
                \App\Domain\Workflows\WorkflowGuard::schedule($person->id, $shift->work_date->toDateString());

                if (!$person->is_active || (int) $shift->employee_id !== (int) $person->id
                    || $shift->status !== ShiftAssignment::SCHEDULED) {
                    $this->reject('shift', 'This scheduled shift is no longer available.');
                }

                $team = $person->currentMembership()->with('team')->first()?->team;
                if (!$shift->matchesActiveTeam($team)) {
                    if ($type === AttendancePunch::OUT) {
                        $this->reject('shift', 'Your team changed. Use Request Clock Out in My Attendance for the original shift.');
                    }
                    $this->reject('shift', 'Ask HR to verify your current team assignment before attendance.');
                }

                $now = CarbonImmutable::now('UTC');
                if (config('company_policy.enabled')) $attempt = ['punch_type'=>$type,'attempted_at_utc'=>$now->toIso8601String()];
                $clockInEarliest = $shift->starts_at_utc->subMinutes(60);
                $clockInLatest = $shift->clockInDeadline();

                // Time reported by geolocation callback, not the OS time from the user form.
                $receivedAt = (int) $gps['position_time_ms'];
                $ageMs = $now->getTimestampMs() - $receivedAt;
                if ($ageMs < -15000 || $ageMs > 90000) {
                    $this->reject('position_time_ms', 'GPS is stale. Refresh your location and try again.');
                }

                $site = $shift->worksite;
                try {
                    $distance = AttendanceRules::checkLocation(
                        $shift->policy_type, (float) $gps['latitude'], (float) $gps['longitude'],
                        (float) $gps['accuracy_m'], $site?->toArray(), radiusCap: config('company_policy.enabled') ? 30 : null
                    );
                } catch (DomainException $ex) {
                    $this->reject('latitude', $ex->getMessage());
                }

                $session = AttendanceSession::query()
                    ->where('shift_assignment_id', $shift->id)->lockForUpdate()->first();

                if ($type === AttendancePunch::IN) {
                    if ($now->lessThan($clockInEarliest) || $now->greaterThan($clockInLatest)) {
                        $this->reject('shift', 'Clock In is allowed 60 minutes before shift start until 120 minutes after shift end.');
                    }
                    $lateSeconds = max(0,$now->getTimestamp() - $shift->starts_at_utc->getTimestamp());
                    if (config('company_policy.enabled') && $shift->policy_type === 'ms' && $lateSeconds > 900
                        && !\App\Models\AttendanceCase::where('shift_assignment_id',$shift->id)->where('kind','late_in')
                            ->where('status','approved')->where('scheduled_start',$shift->starts_at_utc)->exists()) {
                        $this->reject('shift','More than 15 minutes late. Request a Clock In unlock in My Attendance.');
                    }
                    if ($session) {
                        $this->reject('shift', 'Clock In has already been recorded for this shift.');
                    }
                    if (AttendanceSession::query()->where('employee_id', $person->id)
                        ->where('status', AttendanceSession::OPEN)->exists()) {
                        $this->reject('shift', 'You already have an open attendance session. Clock Out first.');
                    }

                    $session = AttendanceSession::query()->create([
                        'employee_id' => $person->id,
                        'shift_assignment_id' => $shift->id,
                        'team_id' => $shift->team_id, 'policy_type' => $shift->policy_type,
                        'work_date' => $shift->work_date->toDateString(),
                        'timezone' => $shift->timezone,
                        'status' => AttendanceSession::OPEN,
                        'late_seconds' => config('company_policy.enabled') && $shift->policy_type === 'ms' ? $lateSeconds : null,
                        'clock_in_at_utc' => $now,
                    ]);
                } elseif ($type === AttendancePunch::OUT) {
                    if (!$session || $session->status !== AttendanceSession::OPEN) {
                        $this->reject('shift', 'No open Clock In found for this shift.');
                    }
                    if ($now->gt($shift->clockOutDeadline())) {
                        $this->reject('shift', 'Clock Out window expired. Submit a Missing Clock Out request with the actual checkout time.');
                    }
                    if ($now->lessThan($session->clock_in_at_utc)) {
                        $this->reject('shift', 'Clock Out cannot precede Clock In.');
                    }
                } else {
                    $this->reject('type', 'Invalid punch type.');
                }

                $punch = $session->punches()->create([
                    'evidence_type' => $proof ? 'face_verification' : 'photo',
                    'punch_type' => $type, 'recorded_at_utc' => $now,
                    'latitude' => $gps['latitude'], 'longitude' => $gps['longitude'],
                    'accuracy_m' => (int) ceil((float) $gps['accuracy_m']),
                    'worksite_id' => $shift->worksite_id,
                    'distance_m' => $distance,
                    'evidence_private_path' => $path,
                    'evidence_sha256' => $sha,
                    'flags' => ['client_location_age_ms' => max(0, $ageMs)],
                ]);

                if ($proof) FacePilot::link($proof, $person, $shift->id, $type, $punch->id);

                if ($type === AttendancePunch::OUT) {
                    $duration = AttendanceRules::elapsedMinutes($session->clock_in_at_utc, $now);
                    $planned = max(1, (int) round(
                        ($shift->ends_at_utc->getTimestamp() - $shift->starts_at_utc->getTimestamp()) / 60
                    ));
                    $policy = config('company_policy.enabled');
                    $break = $policy ? ($gps['unpaid_break_minutes'] ?? null) : 0;
                    if ($break === null || !is_numeric($break) || (int)$break < 0 || (int)$break > $duration)
                        $this->reject('unpaid_break_minutes', 'Enter unpaid break minutes between zero and the elapsed time.');
                    $effective = $duration - (int)$break;
                    $session->update([
                        'clock_out_at_utc' => $now,
                        'elapsed_minutes' => $duration,
                        'effective_minutes' => $policy ? $effective : null,
                        'unpaid_break_minutes' => $policy ? (int)$break : null,
                        'status' => AttendanceRules::durationStatus($shift->policy_type, $effective, max(1,$planned - (int)$break)),
                    ]);
                }

                return $session->fresh(['assignment.shiftTemplate', 'punches']);
            });
        } catch (\Throwable $exception) {
            if ($path !== null) {
                $evidence->delete($path);
            }
            if ($attempt !== null && $exception instanceof ValidationException) {
                \App\Models\MasterAuditLog::create(['actor_id'=>auth()->id(),'entity'=>'shift_assignments','record_id'=>$candidate->id,
                    'action'=>'attendance_declined','details'=>[...$attempt,'reason'=>collect($exception->errors())->flatten()->first()]]);
            }
            throw $exception;
        }
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
