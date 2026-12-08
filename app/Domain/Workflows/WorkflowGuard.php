<?php
namespace App\Domain\Workflows;
use App\Models\LeaveRequest;
use Illuminate\Validation\ValidationException;

final class WorkflowGuard
{
    public static function schedule(int $employeeId, string $date): void
    {
        if (LeaveRequest::query()->where('employee_id', $employeeId)->covering($date)->exists()) {
            self::reject('Approved leave covers this date. Cancel the leave before editing the schedule.');
        }
    }
    public static function reject(string $message): never
    {
        throw ValidationException::withMessages(['workflow'=>$message]);
    }
}
