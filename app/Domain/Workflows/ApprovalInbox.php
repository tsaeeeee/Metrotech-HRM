<?php
namespace App\Domain\Workflows;

use App\Models\{AttendanceCase, LeaveRequest, PayrollEntry, User};
use App\Domain\Payroll\PayrollManager;
use Illuminate\Support\Facades\DB;

final class ApprovalInbox
{
    public function query(User $user, bool $history = false, bool $monitor = false)
    {
        $leaves=LeaveRequest::query(); $cases=AttendanceCase::query();
        foreach ([$leaves,$cases] as $query) {
            WorkflowAccess::scope($query,$user);
            if ($history) $query->whereIn('status',['approved','rejected','cancelled']);
            elseif (!$monitor) {
                $query->whereIn('status',['pending','reviewed'])
                    ->whereIn('team_id',WorkflowAccess::managedTeams($user)->select('teams.id'))
                    ->where(function ($q) use ($user, $query, $cases) {
                        $q->where(fn ($other) => $other->where('employee_id','!=',$user->employee?->id ?? 0)
                            ->where('requested_by','!=',$user->id));
                        if ($query === $cases && $user->hasRole('team_lead') && $user->employee) {
                            $q->orWhere(fn ($own) => $own->where('kind','missing_out')
                                ->where('employee_id',$user->employee->id)->where('requested_by',$user->id)
                                ->whereIn('team_id',WorkflowAccess::soleLeadTeams($user)->select('teams.id')));
                        }
                    });
            }
        }
        if (!$history && !$monitor) {
            $cases->where(fn ($q) => $q->whereNotIn('kind', AttendanceCase::ORIGINAL_LEAD_ONLY)
                ->orWhereIn('team_id',WorkflowAccess::originalLeadTeams($user)->select('teams.id')));
        }
        $leaves->selectRaw("id,employee_id,team_id,type AS detail,status,date_from AS starts,date_to AS ends,updated_at,'leave' AS kind,0 AS changes");
        $cases->selectRaw("id,employee_id,team_id,kind AS detail,status,work_date AS starts,work_date AS ends,updated_at,'attendance' AS kind,
            CASE WHEN kind='missing_out' AND requested_by=decided_by AND status='approved' THEN 1 ELSE 0 END AS changes");
        $union=$leaves->toBase()->unionAll($cases->toBase());
        if ($history || $monitor) {
            $payroll=PayrollEntry::query();
            app(PayrollManager::class)->scope($payroll,$user);
            if ($history) $payroll->whereIn('status',['approved','paid','void']);
            $payroll->selectRaw("id,employee_id,team_id,'payroll' AS detail,status,period AS starts,period AS ends,updated_at,'payroll' AS kind,0 AS changes");
            $union->unionAll($payroll->toBase());
        }
        return DB::query()->fromSub($union,'queue')
            ->join('employees','employees.id','=','queue.employee_id')->leftJoin('teams','teams.id','=','queue.team_id')
            ->select(['queue.*','employees.full_name','employees.employee_number','teams.name as team_name']);
    }
}
