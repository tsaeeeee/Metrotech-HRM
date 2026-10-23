<?php
namespace App\Domain\Workflows;
use App\Models\LeaveRequest;
use App\Models\WeeklyTimesheet;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class WorkflowGuard
{
    // Call while holding the employee lock, shared by punches, roster edits and approvals.
    public static function period(int $employeeId, string $date): void
    {
        $week = CarbonImmutable::parse($date, 'Asia/Jakarta')->startOfWeek()->toDateString();
        if (WeeklyTimesheet::query()->where('employee_id', $employeeId)->whereDate('week_start', $week)
            ->whereIn('status', ['submitted', 'pending', 'approved'])->exists()) {
            self::reject('This week is under approval or approved. Return or reopen the timesheet first.');
        }
    }
    public static function schedule(int $employeeId, string $date): void
    {
        self::period($employeeId, $date);
        if (LeaveRequest::query()->where('employee_id', $employeeId)->covering($date)->exists()) {
            self::reject('Approved leave covers this date. Cancel the leave before editing the schedule.');
        }
    }
    public static function reject(string $message): never
    {
        throw ValidationException::withMessages(['workflow'=>$message]);
    }
}
