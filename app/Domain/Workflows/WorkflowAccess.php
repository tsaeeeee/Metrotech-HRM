<?php
namespace App\Domain\Workflows;
use App\Models\User;

final class WorkflowAccess
{
    public static function groupTeams(User $user)
    {
        return \App\Models\Team::query()->where('is_active', true)->where('group_leader_id', $user->id)
            ->when(!config('company_policy.enabled') || !$user->is_active || $user->employee()->where('is_active', false)->exists(),
                fn ($q) => $q->whereRaw('1 = 0'));
    }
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
        return $user->is_active && (($user->hasRole('hr_admin') || (!config('company_policy.enabled') && $user->hasRole('executive'))) || self::own($user, $employeeId) || self::groupTeams($user)->whereKey($teamId)->exists()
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
        return !self::own($user, $employeeId) && ((!config('company_policy.enabled') && $user->hasRole('hr_admin'))
            || ($user->hasRole('team_lead') && $user->leadTeams()->where('teams.is_active',true)->whereKey($teamId)->exists()));
    }
    public static function decide(User $user, int $employeeId, ?int $teamId = null, ?int $reviewedBy = null, ?int $requestedBy = null): bool
    {
        if (self::own($user, $employeeId)) return false;
        if (!config('company_policy.enabled')) return $user->hasRole('executive');
        return $teamId !== null && $reviewedBy !== null && $user->id !== $reviewedBy && $user->id !== $requestedBy && self::groupTeams($user)->whereKey($teamId)->exists();
    }
    public static function scope($query, User $user): void
    {
        if (($user->hasRole('hr_admin') || (!config('company_policy.enabled') && $user->hasRole('executive')))) return;
        $query->where(function ($q) use ($user) {
            $q->where('employee_id', $user->employee()->value('id') ?? 0);
            if (config('company_policy.enabled')) $q->orWhereIn('team_id', self::groupTeams($user)->select('teams.id'));
            if ($user->hasRole('team_lead')) $q->orWhereIn('team_id', $user->leadTeams()->select('teams.id'));
        });
    }
}
