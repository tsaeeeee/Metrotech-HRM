<?php
namespace App\Domain\Notifications;

use App\Models\{User, Employee, AttendanceCase, LeaveRequest, PayrollEntry};
use App\Domain\Workflows\WorkflowAccess;
use App\Domain\Payroll\PayrollManager;
use Illuminate\Support\Facades\{DB, Queue};
use App\Jobs\SendWorkflowDigest;

final class WorkflowMail
{
    public function workflow($event): void
    {
        if (!config('workflow_mail.enabled') || !$event->leave_request_id) return;
        $r=LeaveRequest::find($event->leave_request_id);
        if (!$r) return;
        if (in_array($event->action,['requested','backup_assigned'],true)) {
            $this->record('leave',$r,$event->action,'approver','workflow:'.$event->id,$event->actor_id);
            if ($event->action==='requested' && app(\App\Domain\Workflows\LeaveCoverage::class)->inspect($r)['gaps'])
                $this->record('leave',$r,$event->action,'hr','workflow:'.$event->id,$event->actor_id);
        }
        if (in_array($event->action,['approve','reject','cancel'],true)) {
            $this->record('leave',$r,$event->action,'employee','workflow:'.$event->id,$event->actor_id);
            $this->record('leave',$r,$event->action,'hr','workflow:'.$event->id,$event->actor_id);
        }
        $this->record('leave',$r,$event->action,'observer','workflow:'.$event->id,$event->actor_id);
    }
    public function payroll($event): void
    {
        if (!config('workflow_mail.enabled')) return;
        $r=PayrollEntry::find($event->payroll_entry_id);
        if (!$r || in_array($event->action,['created','updated'],true)) return;
        if ($event->action==='submit') $this->record('payroll',$r,$event->action,'approver','payroll:'.$event->id,$event->actor_id);
        if (in_array($event->action,['approve','return'],true)) $this->record('payroll',$r,$event->action,'hr','payroll:'.$event->id,$event->actor_id);
        $this->record('payroll',$r,$event->action,'observer','payroll:'.$event->id,$event->actor_id);
    }
    public function attendance($audit): void
    {
        if (!config('workflow_mail.enabled') || $audit->entity!=='attendance_cases') return;
        $r=AttendanceCase::find($audit->record_id);
        if (!$r) return;
        $event='attendance:'.$audit->id;
        if (in_array($audit->action,['requested','cancellation_requested','schedule_change_requested'],true)) $this->record('attendance',$r,$audit->action,'approver',$event,$audit->actor_id);
        elseif (in_array($audit->action,['approved','rejected'],true)) {
            $this->record('attendance',$r,$audit->action,'employee',$event,$audit->actor_id);
            $this->record('attendance',$r,$audit->action,'hr',$event,$audit->actor_id);
        } else return;
        $this->record('attendance',$r,$audit->action,'observer',$event,$audit->actor_id);
    }
    public function schedule($audit): void
    {
        if (!config('workflow_mail.enabled') || !in_array($audit->entity,['shift_assignments','roster_day_marks']) || !in_array($audit->action,['created','updated','deleted'])) return;
        if (!User::find($audit->actor_id)?->hasRole('hr_admin')) return;
        $after=$audit->details['after'] ?? []; $before=$audit->details['before'] ?? [];
        $fields=['employee_id','work_date','team_id','shift_template_id','worksite_id','starts_at_utc','ends_at_utc','status','mark'];
        if ($audit->action==='updated' && array_intersect_key($before,array_flip($fields))===array_intersect_key($after,array_flip($fields))) return;
        $employee=Employee::find($after['employee_id'] ?? $before['employee_id'] ?? 0);
        if ($employee?->user_id) $this->record('schedule',$employee,'updated','employee','schedule:'.$audit->id,$audit->actor_id);
    }
    public function backupSchedule(int $employeeId,int $leaveId,string $date): void
    {
        if (!config('workflow_mail.enabled')) return;
        $employee=Employee::find($employeeId);
        if ($employee?->user_id) $this->record('schedule',$employee,'updated','employee','leave-backup:'.$leaveId.':'.$date,null);
    }
    private function record(string $source,$record,string $action,string $audience,string $eventKey,?int $actor): void
    {
        DB::transaction(function () use ($source,$record,$action,$audience,$eventKey,$actor) {
            // Select the audience first, instead of loading every account and
            // running several authorization queries per user for every roster cell.
            $users=match($audience) {
                'observer'=>User::where('role','executive'),
                'hr'=>User::where('role','hr_admin'),
                'approver'=>$source==='attendance' && in_array($record->kind, AttendanceCase::ORIGINAL_LEAD_ONLY, true)
                    ? WorkflowAccess::originalLeadApprovers($record->team_id,$record->employee_id,$record->requested_by)
                    : WorkflowAccess::approvers($record->team_id ?? 0,$record->employee_id,$record->requested_by ?? $record->submitted_by),
                default=>User::whereKey($source==='schedule' ? $record->user_id : Employee::whereKey($record->employee_id)->value('user_id')),
            };
            foreach ($users->where('is_active',true)->where('id','!=',$actor ?? 0)->with('employee')->get() as $user) {
                if (!$this->allowed($user,$source,$record->id,$action,$audience,$record)) continue;
                $topic=$audience==='hr' && $source==='leave' && $action==='requested' ? 'coverage' : ($audience==='observer' ? 'monitoring' : ($source==='payroll' ? 'payroll' : ($source==='schedule' ? 'schedule' : ($audience==='employee' ? 'results' : 'approvals'))));
                $pending=DB::table('workflow_mail')->where('user_id',$user->id)->where('topic',$topic)->where('status','pending')->exists();
                $inserted=DB::table('workflow_mail')->insertOrIgnore(['user_id'=>$user->id,'source'=>$source,'record_id'=>$record->id,
                    'action'=>$action,'audience'=>$audience,'topic'=>$topic,'event_key'=>$eventKey,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
                if ($inserted && !$pending) Queue::connection('payroll')->later(10,new SendWorkflowDigest($user->id,$topic),'','notifications');
            }
        });
    }
    public function allowed(User $user,string $source,int $id,string $action,string $audience,$r=null): bool
    {
        if (!WorkflowAccess::active($user)) return false;
        if ($source==='schedule') return in_array($user->role,['employee','team_lead'],true) && WorkflowAccess::own($user,$id);
        $r ??= match($source) {'leave'=>LeaveRequest::find($id),'attendance'=>AttendanceCase::find($id),'payroll'=>PayrollEntry::find($id),default=>null};
        if (!$r) return false;
        if ($audience==='observer') return $user->hasRole('executive');
        if ($user->hasRole('executive')) return false;
        if ($audience==='hr') {
            if (!$user->hasRole('hr_admin')) return false;
            if ($source==='leave' && $action==='requested') return in_array($r->status,['pending','reviewed'],true)
                && count(app(\App\Domain\Workflows\LeaveCoverage::class)->inspect($r)['gaps'])>0;
            return true;
        }
        if ($source==='payroll') return $audience==='approver' && app(PayrollManager::class)->canDecide($user,$r);
        if ($audience==='employee') return WorkflowAccess::own($user,$r->employee_id);
        // Old queued reviewer/final messages are rechecked against today's permissions.
        return ($source==='attendance' ? WorkflowAccess::decideAttendance($user,$r)
            : WorkflowAccess::decide($user,$r->employee_id,$r->team_id,null,$r->requested_by))
            && in_array($r->status,['pending','reviewed'],true);
    }
}
