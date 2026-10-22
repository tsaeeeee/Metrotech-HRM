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
        UploadedFile $selfie, AttendanceEvidence $evidence): AttendanceSession
    {
        // Private photo created first; failure or DB rollback cleans it up.
        $path = null;

        try {
            [$path, $sha] = $evidence->store($selfie);

            return DB::transaction(function () use ($employee, $candidate, $type, $gps, $path, $sha): AttendanceSession {
                $person = Employee::query()->lockForUpdate()->findOrFail($employee->id);
                $shift = ShiftAssignment::query()->with('worksite')
                    ->lockForUpdate()->findOrFail($candidate->id);
                \App\Domain\Workflows\WorkflowGuard::schedule($person->id, $shift->work_date->toDateString());

                if (!$person->is_active || (int) $shift->employee_id !== (int) $person->id
                    || $shift->status !== ShiftAssignment::SCHEDULED) {
                    $this->reject('shift', 'This scheduled shift is no longer available.');
                }

                $team = $person->currentMembership()->with('team')->first()?->team;
                if (!$team || !$team->is_active || (int) $team->id !== (int) $shift->team_id
                    || $team->policy_type !== $shift->policy_type) {
                    $this->reject('shift', 'Ask HR to verify your current team assignment before attendance.');
                }

                $now = CarbonImmutable::now('UTC');
                $clockInEarliest = $shift->starts_at_utc->subMinutes(60);
                $clockInLatest = $shift->ends_at_utc->addMinutes(120);
                $clockOutLatest = $shift->ends_at_utc->addHours(240 / 60);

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
                        (float) $gps['accuracy_m'], $site?->toArray()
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
                        'clock_in_at_utc' => $now,
                    ]);
                } elseif ($type === AttendancePunch::OUT) {
                    if (!$session || $session->status !== AttendanceSession::OPEN) {
                        $this->reject('shift', 'No open Clock In found for this shift.');
                    }
                    if ($now->greaterThan($clockOutLatest)) {
                        $this->reject('shift', 'Clock Out window has expired. Contact HR for a correction.');
                    }
                    if ($now->lessThan($session->clock_in_at_utc)) {
                        $this->reject('shift', 'Clock Out cannot precede Clock In.');
                    }
                } else {
                    $this->reject('type', 'Invalid punch type.');
                }

                $session->punches()->create([
                    'punch_type' => $type, 'recorded_at_utc' => $now,
                    'latitude' => $gps['latitude'], 'longitude' => $gps['longitude'],
                    'accuracy_m' => (int) ceil((float) $gps['accuracy_m']),
                    'worksite_id' => $shift->worksite_id,
                    'distance_m' => $distance,
                    'evidence_private_path' => $path,
                    'evidence_sha256' => $sha,
                    'flags' => ['client_location_age_ms' => max(0, $ageMs)],
                ]);

                if ($type === AttendancePunch::OUT) {
                    $duration = AttendanceRules::elapsedMinutes($session->clock_in_at_utc, $now);
                    $planned = max(1, (int) round(
                        ($shift->ends_at_utc->getTimestamp() - $shift->starts_at_utc->getTimestamp()) / 60
                    ));
                    $session->update([
                        'clock_out_at_utc' => $now,
                        'elapsed_minutes' => $duration,
                        'status' => AttendanceRules::durationStatus($shift->policy_type, $duration, $planned),
                    ]);
                }

                return $session->fresh(['assignment.shiftTemplate', 'punches']);
            });
        } catch (\Throwable $exception) {
            if ($path !== null) {
                $evidence->delete($path);
            }
            throw $exception;
        }
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
