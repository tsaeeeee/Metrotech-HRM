<?php
namespace App\Domain\Notifications;
use App\Models\{User,Employee,LeaveRequest,WeeklyTimesheet,PayrollEntry};
use App\Domain\Workflows\WorkflowAccess;
use Illuminate\Support\Facades\{DB,Queue};
use App\Jobs\SendWorkflowDigest;

final class WorkflowMail
{
 public function workflow($event): void {
  if (!config('workflow_mail.enabled')) return;
  $source=$event->leave_request_id ? 'leave' : 'timesheet';
  $record=$source==='leave' ? LeaveRequest::find($event->leave_request_id) : WeeklyTimesheet::find($event->weekly_timesheet_id);
  if (!$record) return;
  $action=$event->action;
  $audience=match(true) {
   ($source==='leave' && $action==='requested') || ($source==='timesheet' && in_array($action,['send_review','correction'])) => 'reviewer',
   in_array($action,['approve','reject','return','reopen','cancel']) => 'employee',
   default => null,
  };
  if ($audience) $this->record($source,$record->id,$action,$audience,'workflow:'.$event->id,$event->actor_id);
 }
 public function payroll($event): void {
  if (!config('workflow_mail.enabled')) return;
  $audience=match($event->action){'approve','return'=>'hr',default=>null};
  if ($audience) $this->record('payroll',$event->payroll_entry_id,$event->action,$audience,'payroll:'.$event->id,$event->actor_id);
 }
 public function schedule($audit): void {
  if (!config('workflow_mail.enabled') || !in_array($audit->entity,['shift_assignments','roster_day_marks']) || !in_array($audit->action,['created','updated','deleted'])) return;
  if (!User::find($audit->actor_id)?->hasRole('hr_admin')) return;
  $after=$audit->details['after'] ?? []; $before=$audit->details['before'] ?? [];
  $fields=['employee_id','work_date','team_id','shift_template_id','worksite_id','starts_at_utc','ends_at_utc','status','mark'];
  if ($audit->action==='updated' && array_intersect_key($before,array_flip($fields))===array_intersect_key($after,array_flip($fields))) return;
  $employee=Employee::find($after['employee_id'] ?? $before['employee_id'] ?? 0);
  if ($employee?->user_id) $this->record('schedule',$employee->id,'updated','employee','schedule:'.$audit->id,$audit->actor_id);
 }
 private function record(string $source,int $id,string $action,string $audience,string $eventKey,?int $actor): void {
  DB::transaction(function() use($source,$id,$action,$audience,$eventKey,$actor){
   foreach(User::where('is_active',true)->get() as $user){
    if ($user->id===$actor || !$this->allowed($user,$source,$id,$action,$audience)) continue;
    $topic=$source==='payroll' ? 'payroll' : ($source==='schedule' ? 'schedule' : ($audience==='employee' ? 'results' : 'approvals'));
    $inserted=DB::table('workflow_mail')->insertOrIgnore(['user_id'=>$user->id,'source'=>$source,'record_id'=>$id,'action'=>$action,'audience'=>$audience,'topic'=>$topic,'event_key'=>$eventKey,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
    if($inserted) Queue::connection('payroll')->later(120,new SendWorkflowDigest($user->id,$topic),'','notifications');
   }
  });
 }
 public function allowed(User $user,string $source,int $id,string $action,string $audience): bool {
  if ($user->role==='executive') return false;
  if (!$user->is_active || ($user->employee && !$user->employee->is_active)) return false;
  if ($source==='schedule') return in_array($user->role,['employee','team_lead']) && $user->employee?->id===$id;
  $r=match($source){'leave'=>LeaveRequest::find($id),'timesheet'=>WeeklyTimesheet::find($id),'payroll'=>PayrollEntry::find($id),default=>null};
  if (!$r) return false;
  if ($source==='payroll') {
   if ($audience==='executive') return $user->hasRole('executive') && $r->status==='submitted' && $r->created_by!==$user->id && $user->employee?->id!==$r->employee_id;
   return $user->hasRole('hr_admin') && in_array($r->status,['approved','draft']);
  }
  if ($audience==='employee') return in_array($user->role,['employee','team_lead']) && WorkflowAccess::own($user,$r->employee_id);
  if ($audience==='executive') return WorkflowAccess::decide($user,$r->employee_id,$r->team_id,$r->reviewed_by,$r->requested_by) && $r->status===($source==='leave'?'reviewed':'pending');
  return WorkflowAccess::review($user,$r->employee_id,$r->team_id) && in_array($r->status,$source==='leave'?['pending']:['submitted','returned','reopened']);
 }
}
