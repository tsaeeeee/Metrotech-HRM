<?php

namespace App\Domain\Attendance;

use App\Domain\Workflows\WorkflowGuard;
use App\Models\{AttendanceActivity, AttendanceCase, AttendanceSession, ShiftAssignment};
use App\Support\MasterAudit;
use Carbon\CarbonImmutable;

/** Both submission and approval hold the employee lock in the caller's transaction. */
final class MissingClockIn
{
    public static function resolve(int $employeeId, string $date, ?int $shiftId): ShiftAssignment
    {
        $shift = ShiftAssignment::where('employee_id', $employeeId)
            ->whereDate('work_date', $date)->where('status', ShiftAssignment::SCHEDULED)
            ->when($shiftId !== null, fn ($q) => $q->whereKey($shiftId))
            ->lockForUpdate()->first();
        if (!$shift || now('UTC')->lte($shift->clockInDeadline())) {
            WorkflowGuard::reject('Choose a scheduled shift after its Clock In window has closed.');
        }
        if (AttendanceSession::where('shift_assignment_id', $shift->id)->exists()) {
            WorkflowGuard::reject('Attendance already exists. Use Missing Clock Out or Attendance time correction.');
        }
        return $shift;
    }

    public static function snapshot(ShiftAssignment $shift): array
    {
        return [
            'template' => $shift->shift_template_id, 'worksite' => $shift->worksite_id,
            'policy' => $shift->policy_type, 'timezone' => $shift->timezone,
            'end' => $shift->ends_at_utc->timestamp,
        ];
    }

    public static function validateInterval(ShiftAssignment $shift, CarbonImmutable $in, CarbonImmutable $out, int $break): void
    {
        if ($in->gte($shift->ends_at_utc) || $out->lte($shift->starts_at_utc)
            || $out->isFuture() || $in->lt($shift->starts_at_utc->subHours(4))
            || $out->gt($shift->ends_at_utc->addHours(4)) || $in->gte($out)
            || $out->timestamp - $in->timestamp > 86400
            || $break < 0 || $break >= AttendanceRules::elapsedMinutes($in, $out)) {
            WorkflowGuard::reject('Enter actual times overlapping the selected shift, within 24 hours, with a break shorter than the time worked. Future times are not allowed.');
        }

        // An approved Missing Clock Out leaves the raw checkout null. Use the
        // reported interval for overlap checks, including overnight work.
        $employeeId = $shift->employee_id;
        $sessions = AttendanceSession::where('employee_id', $employeeId)
            ->where('clock_in_at_utc', '<', $out)
            ->where(fn ($q) => $q->where('clock_out_at_utc', '>', $in)
                ->orWhere(fn ($q) => $q->whereNull('clock_out_at_utc')->where('clock_in_at_utc', '>', $in->subDay())))
            ->with('requests')->get();
        foreach ($sessions as $session) {
            $end = $session->clock_out_at_utc
                ?? $session->requests->where('kind', 'missing_out')->where('status', 'approved')->first()?->claimed_out;
            if (!$end || $end->gt($in)) {
                WorkflowGuard::reject('This interval overlaps another attendance session. Resolve any open Clock Out first.');
            }
        }
        if (AttendanceCase::where('employee_id', $employeeId)->where('kind', 'correction')
            ->where('status', 'approved')->where('claimed_in', '<', $out)->where('claimed_out', '>', $in)->exists()
            || AttendanceActivity::whereIn('attendance_case_id', AttendanceCase::where('employee_id', $employeeId)->select('id'))
                ->where('started_at', '<', $out)->where('ended_at', '>', $in)->exists()) {
            WorkflowGuard::reject('Another reported work interval overlaps this request.');
        }
    }

    public static function approve(AttendanceCase $case): void
    {
        $shift = self::resolve($case->employee_id, $case->work_date->toDateString(), $case->shift_assignment_id);
        if ((int) $shift->id !== (int) $case->shift_assignment_id || (int) $shift->team_id !== (int) $case->team_id
            || !$shift->starts_at_utc->equalTo($case->scheduled_start)
            || self::snapshot($shift) != $case->attendance_snapshot) {
            WorkflowGuard::reject('The original shift changed. Reject this request and check the roster.');
        }

        $in = $case->claimed_in;
        $out = $case->claimed_out;
        $break = $case->unpaid_break_minutes;
        self::validateInterval($shift, $in, $out, $break);
        $minutes = AttendanceRules::elapsedMinutes($in, $out);
        // A closed, approved manual session only. No device punch, location or photo is generated.
        $session = AttendanceSession::create([
            'employee_id' => $shift->employee_id, 'shift_assignment_id' => $shift->id,
            'team_id' => $shift->team_id, 'policy_type' => $shift->policy_type,
            'timezone' => $shift->timezone, 'work_date' => $case->work_date->toDateString(),
            'status' => 'corrected', 'clock_in_at_utc' => $in, 'clock_out_at_utc' => $out,
            'elapsed_minutes' => $minutes, 'unpaid_break_minutes' => $break, 'effective_minutes' => $minutes - $break,
            'late_seconds' => config('company_policy.enabled') && $shift->policy_type === 'ms'
                ? max(0, $in->timestamp - $shift->starts_at_utc->timestamp) : null,
        ]);
        MasterAudit::record($session, 'manual_attendance_approved');
    }
}
