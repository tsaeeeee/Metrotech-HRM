<?php
namespace App\Domain\Workflows;
use App\Models\User;

final class WorkflowAccess
{
    public static function own(User $user, int $employeeId): bool
    {
        return $user->employee()->whereKey($employeeId)->exists();
    }
    public static function selfService(User $user, int $employeeId): bool
    {
        // Keep ownership separate: Executive must still never approve their own records.
        return $user->is_active && !$user->hasRole('executive') && self::own($user, $employeeId);
    }
    public static function view(User $user, int $employeeId, int $teamId): bool
    {
        return $user->is_active && (($user->hasRole('hr_admin') || $user->hasRole('executive')) || self::own($user, $employeeId)
            || ($user->hasRole('team_lead') && $user->leadTeams()->whereKey($teamId)->exists()));
    }
    public static function timesheet(User $user, int $employeeId, int $teamId): bool
    {
        if (!self::view($user, $employeeId, $teamId)) return false;
        foreach ([\App\Models\TeamMembership::class, \App\Models\ShiftAssignment::class,
            \App\Models\LeaveRequest::class, \App\Models\WeeklyTimesheet::class] as $model) {
            if ($model::query()->where('employee_id', $employeeId)->where('team_id', $teamId)->exists()) return true;
        }
        return false;
    }
    public static function review(User $user, int $employeeId, int $teamId): bool
    {
        return !self::own($user, $employeeId) && ($user->hasRole('hr_admin')
            || ($user->hasRole('team_lead') && $user->leadTeams()->whereKey($teamId)->exists()));
    }
    public static function decide(User $user, int $employeeId): bool
    {
        return $user->hasRole('executive') && !self::own($user, $employeeId);
    }
    public static function scope($query, User $user): void
    {
        if (($user->hasRole('hr_admin') || $user->hasRole('executive'))) return;
        $query->where(function ($q) use ($user) {
            $q->where('employee_id', $user->employee()->value('id') ?? 0);
            if ($user->hasRole('team_lead')) $q->orWhereIn('team_id', $user->leadTeams()->select('teams.id'));
        });
    }
}
