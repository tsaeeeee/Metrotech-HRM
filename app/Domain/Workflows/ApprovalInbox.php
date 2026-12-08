<?php
namespace App\Domain\Workflows;

use App\Models\{AttendanceCase, LeaveRequest, User};
use Illuminate\Support\Facades\DB;

final class ApprovalInbox
{
    public function query(User $user, bool $history = false)
    {
        $leaves=LeaveRequest::query(); $cases=AttendanceCase::query();
        foreach ([$leaves,$cases] as $query) {
            WorkflowAccess::scope($query,$user);
            $query->where('employee_id','!=',$user->employee()->value('id') ?? 0);
            if ($history) {
                $query->whereIn('status',['approved','rejected','cancelled']);
            } elseif (config('company_policy.enabled')) {
                $leadTeams=$user->leadTeams()->where('teams.is_active',true)->select('teams.id');
                if (!$user->hasRole('team_lead')) $leadTeams->whereRaw('1 = 0');
                $query->where(fn ($stages) => $stages
                    ->where(fn ($first) => $first->where('status','pending')->whereIn('team_id',$leadTeams))
                    ->orWhere(fn ($final) => $final->where('status','reviewed')->whereNotNull('reviewed_by')
                        ->where('reviewed_by','!=',$user->id)->where('requested_by','!=',$user->id)
                        ->whereIn('team_id',WorkflowAccess::groupTeams($user)->select('teams.id'))));
            } elseif ($user->hasRole('executive')) {
                $query->where('status','reviewed');
            } elseif (in_array($user->role,['hr_admin','team_lead'],true)) {
                $query->where('status','pending');
            } else $query->whereRaw('1 = 0');
        }
        $leaves->selectRaw("id,employee_id,team_id,type AS detail,status,date_from AS starts,date_to AS ends,updated_at,'leave' AS kind,0 AS changes");
        $cases->selectRaw("id,employee_id,team_id,kind AS detail,status,work_date AS starts,work_date AS ends,updated_at,'attendance' AS kind,0 AS changes");
        return DB::query()->fromSub($leaves->toBase()->unionAll($cases->toBase()),'queue')
            ->join('employees','employees.id','=','queue.employee_id')->join('teams','teams.id','=','queue.team_id')
            ->select(['queue.*','employees.full_name','employees.employee_number','teams.name as team_name']);
    }
}
