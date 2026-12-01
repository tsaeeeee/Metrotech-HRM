<?php
namespace App\Domain\Workflows;
use App\Models\{LeaveRequest, User, WeeklyTimesheet};
use Illuminate\Support\Facades\DB;

final class ApprovalInbox
{
    public function query(User $user, bool $history = false)
    {
        $leaves=LeaveRequest::query(); $weeks=WeeklyTimesheet::query();
        WorkflowAccess::scope($leaves,$user); WorkflowAccess::scope($weeks,$user);
        $own=$user->employee()->value('id');
        if ($own) { $leaves->where('employee_id','!=',$own); $weeks->where('employee_id','!=',$own); }
        if ($history) {
            $leaves->whereIn('status',['approved','rejected','cancelled']); $weeks->where('status','approved');
        } elseif (config('company_policy.enabled')) {
            $leadTeams = $user->leadTeams()->where('teams.is_active', true)->select('teams.id');
            if (!$user->hasRole('team_lead')) $leadTeams->whereRaw('1 = 0');
            $finalTeams = WorkflowAccess::groupTeams($user)->select('teams.id');
            foreach ([[$leaves,'pending','reviewed'], [$weeks,'submitted','pending']] as [$query,$first,$final]) {
                $query->where(function ($stages) use ($user,$first,$final,$leadTeams,$finalTeams) {
                    $stages->where(function ($q) use ($first,$leadTeams) {
                        $q->whereIn('team_id',$leadTeams)->where(function ($status) use ($first) {
                            $status->where('status',$first);
                            if ($first === 'submitted') $status->orWhere('status','reopened')->orWhere(fn ($r) => $r->where('status','returned')
                                ->whereHas('corrections',fn ($c) => $c->whereRaw('return_version = COALESCE(weekly_timesheets.correction_cycle, weekly_timesheets.version)')));
                        });
                    })->orWhere(function ($q) use ($user,$first,$final,$finalTeams) {
                        $q->whereIn('team_id',$finalTeams)->where('status',$final)->whereNotNull('reviewed_by')->where('reviewed_by','!=',$user->id);
                        if ($first === 'pending') $q->where('requested_by','!=',$user->id);
                    });
                });
            }
        } elseif ($user->hasRole('executive')) {
            $leaves->where('status','reviewed'); $weeks->where('status','pending');
        } else {
            $leaves->where('status','pending');
            $weeks->where(fn ($q) => $q->whereIn('status',['submitted','reopened'])->orWhere(fn ($q) => $q->where('status','returned')
                ->whereHas('corrections',fn ($c) => $c->whereRaw('return_version = COALESCE(weekly_timesheets.correction_cycle, weekly_timesheets.version)'))));
        }
        $leaves->selectRaw("id, employee_id, team_id, type AS detail, status, date_from AS starts, date_to AS ends, updated_at, 'leave' AS kind, 0 AS changes");
        $weeks->selectRaw("id, employee_id, team_id, 'weekly' AS detail, status, week_start AS starts, week_start AS ends, updated_at, 'timesheet' AS kind, (SELECT COUNT(*) FROM timesheet_corrections WHERE weekly_timesheet_id = weekly_timesheets.id) AS changes");
        return DB::query()->fromSub($leaves->toBase()->unionAll($weeks->toBase()),'queue')
            ->join('employees','employees.id','=','queue.employee_id')->join('teams','teams.id','=','queue.team_id')
            ->select(['queue.*','employees.full_name','employees.employee_number','teams.name as team_name']);
    }
}
