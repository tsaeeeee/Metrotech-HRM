<?php
namespace App\Domain\Workflows;

use App\Models\{Team, User};

final class WorkflowAccess
{
    public static function active(User $user): bool
    {
        $user->loadMissing('employee');
        return $user->is_active && (!$user->employee || $user->employee->is_active);
    }
    public static function groupTeams(User $user)
    {
        return Team::where('is_active', true)->where('group_leader_id', $user->id)
            ->when(!self::active($user) || $user->role === 'executive', fn ($q) => $q->whereRaw('1 = 0'));
    }
    public static function managedTeams(User $user)
    {
        return Team::where('is_active', true)->where(function ($q) use ($user) {
            $q->where('group_leader_id', $user->id);
            if ($user->role === 'team_lead') {
                $q->orWhereIn('id', $user->leadTeams()->select('teams.id'));
            }
        })->when(!self::active($user) || $user->role === 'executive', fn ($q) => $q->whereRaw('1 = 0'));
    }
    public static function own(User $user, int $employeeId): bool
    {
        $user->loadMissing('employee');
        return (int) $user->employee?->id === $employeeId;
    }
    public static function selfService(User $user, int $employeeId): bool
    {
        return self::active($user) && $user->role !== 'executive' && self::own($user, $employeeId);
    }
    public static function view(User $user, int $employeeId, int $teamId): bool
    {
        return self::active($user) && (in_array($user->role, ['hr_admin','executive'], true)
            || self::own($user, $employeeId) || self::managedTeams($user)->whereKey($teamId)->exists());
    }
    // Retained as a capability name for work-interval verification and request UI.
    public static function review(User $user, int $employeeId, int $teamId): bool
    {
        return self::decide($user, $employeeId, $teamId);
    }
    public static function decide(User $user, int $employeeId, ?int $teamId = null, ?int $reviewedBy = null, ?int $requestedBy = null): bool
    {
        return self::active($user) && $user->role !== 'executive' && !self::own($user, $employeeId)
            && $user->id !== $requestedBy && $teamId !== null
            && self::managedTeams($user)->whereKey($teamId)->exists();
    }
    public static function scope($query, User $user): void
    {
        if (!self::active($user)) { $query->whereRaw('1 = 0'); return; }
        if (in_array($user->role, ['hr_admin','executive'], true)) return;
        $query->where(fn ($q) => $q->where('employee_id', $user->employee?->id ?? 0)
            ->orWhereIn('team_id', self::managedTeams($user)->select('teams.id')));
    }
    public static function originalLeadTeams(User $user)
    {
        return Team::where('is_active',true)->whereIn('id',$user->leadTeams()->select('teams.id'))
            ->when(!self::active($user) || $user->role !== 'team_lead', fn ($q) => $q->whereRaw('1 = 0'));
    }

    public static function soleLeadTeams(User $user)
    {
        $otherLeads = User::where('is_active', true)->where('role', 'team_lead')
            ->where('id', '!=', $user->id)
            ->whereDoesntHave('employee', fn ($q) => $q->where('is_active', false));

        return self::originalLeadTeams($user)->whereNotIn('teams.id', fn ($q) => $q
            ->from('team_lead_assignments')->select('team_id')->whereIn('user_id', $otherLeads->select('id')));
    }

    public static function ownCheckout(User $user, int $employeeId, int $teamId, int $requester): bool
    {
        return $user->hasRole('team_lead') && $user->id === $requester && self::own($user, $employeeId)
            && self::soleLeadTeams($user)->whereKey($teamId)->exists();
    }

    public static function decideAttendance(User $user, \App\Models\AttendanceCase $case): bool
    {
        if ($case->kind === 'missing_out' && $case->requested_by && $case->team_id &&
            self::ownCheckout($user, $case->employee_id, $case->team_id, $case->requested_by)) {
            return true;
        }
        return self::decide($user,$case->employee_id,$case->team_id,null,$case->requested_by)
            && (!in_array($case->kind, \App\Models\AttendanceCase::ORIGINAL_LEAD_ONLY, true) || self::originalLeadTeams($user)->whereKey($case->team_id)->exists());
    }

    public static function originalLeadApprovers(int $teamId, int $employeeId, ?int $requestedBy = null)
    {
        return self::approvers($teamId,$employeeId,$requestedBy)->where('role','team_lead')
            ->whereHas('leadTeams',fn ($q) => $q->where('teams.id',$teamId)->where('teams.is_active',true));
    }

    public static function approvers(int $teamId, int $employeeId, ?int $requestedBy = null)
    {
        return User::where('is_active', true)->where('role', '!=', 'executive')
            ->whereDoesntHave('employee', fn ($q) => $q->where('is_active', false)->orWhere('id', $employeeId))
            ->when($requestedBy, fn ($q) => $q->where('id', '!=', $requestedBy))
            ->where(fn ($q) => $q->whereIn('id', Team::whereKey($teamId)->where('is_active', true)->select('group_leader_id'))
                ->orWhere(fn ($tl) => $tl->where('role', 'team_lead')->whereHas('leadTeams', fn ($t) => $t->where('teams.id', $teamId)->where('teams.is_active', true))));
    }
}
