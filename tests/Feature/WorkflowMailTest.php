<?php
namespace Tests\Feature;
use Tests\TestCase;
use Tests\Concerns\WorkflowFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Mail};
use App\Models\{WorkflowEvent,LeaveRequest,PayrollEvent};
use App\Jobs\SendWorkflowDigest;
use App\Domain\Notifications\WorkflowMail;
use App\Mail\WorkflowDigest;

class WorkflowMailTest extends TestCase {
 use RefreshDatabase,WorkflowFixtures;
 public function test_digest_templates_render_with_authenticated_portal_links(): void {
  foreach(['schedule'=>'my.schedule','payroll'=>'payroll.index','results'=>'dashboard','approvals'=>'approvals.index'] as $topic=>$route){
   $html=(new WorkflowDigest($topic))->render();
   $this->assertStringContainsString('Metrotech HRM',$html);
   $this->assertStringContainsString(route($route),$html);
  }
 }
 public function test_leave_approver_employee_and_executive_observer_notifications(): void {
  config(['workflow_mail.enabled'=>true]); Mail::fake();
  $s=$this->person(); $hr=$this->role('hr_admin'); $exec=$this->role('executive');
  $this->actingAs($s['user'])->post(route('leave.store'),$this->leavePayload($s,['date_from'=>now()->addDays(10)->toDateString(),'date_to'=>now()->addDays(11)->toDateString()]))->assertRedirect()->assertSessionHasNoErrors();
  $leave=LeaveRequest::sole();
  $this->assertDatabaseMissing('workflow_mail',['user_id'=>$hr->id]);
  $this->assertDatabaseHas('workflow_mail',['user_id'=>$s['lead']->id,'audience'=>'approver']);
  $this->assertDatabaseHas('workflow_mail',['user_id'=>$exec->id,'audience'=>'observer']);
  $this->leaveAction($s['lead'],$leave,'approve')->assertRedirect()->assertSessionHasNoErrors();
  $this->assertDatabaseHas('workflow_mail',['user_id'=>$s['user']->id,'topic'=>'results']);
  (new SendWorkflowDigest($s['user']->id,'results'))->handle(app(WorkflowMail::class));
  Mail::assertSent(WorkflowDigest::class,fn($m)=>$m->hasTo($s['user']->email));
  (new SendWorkflowDigest($hr->id,'approvals'))->handle(app(WorkflowMail::class));
  Mail::assertSentCount(2); // The employee gets the result; HR gets the completed decision.
  Mail::assertSent(WorkflowDigest::class,fn($m)=>$m->hasTo($hr->email));
  (new SendWorkflowDigest($s['lead']->id,'approvals'))->handle(app(WorkflowMail::class));
  Mail::assertSentCount(2); // The leader's old pending approval notice is now stale.
 }
 public function test_schedule_changes_group_per_employee_and_replay_sends_nothing(): void {
  config(['workflow_mail.enabled'=>true]); Mail::fake();
  $s=$this->person(); $other=$this->person(2); $hr=$this->role('hr_admin');
  $this->actingAs($hr);
  foreach([1,2,3] as $day){
   $shift=$this->shift($s,now()->addDays($day)->toDateString());
   \App\Support\MasterAudit::record($shift,'created');
  }
  $this->assertDatabaseCount('workflow_mail',3);
  $this->assertDatabaseMissing('workflow_mail',['user_id'=>$other['user']->id]);
  $this->assertDatabaseCount('jobs',1);
  $this->travel(121)->seconds();
  while($job=\Illuminate\Support\Facades\Queue::connection('payroll')->pop('notifications')){ $job->fire();$job->delete(); }
  Mail::assertSentCount(1);
  Mail::assertSent(WorkflowDigest::class,function($m)use($s){$m->build();return $m->hasTo($s['user']->email)&&$m->hasFrom('noreply@metrotech.id')&&count($m->to)===1&&!$m->cc&&!$m->bcc&&$m->topic==='schedule';});
  $this->assertSame(3,DB::table('workflow_mail')->where('status','sent')->count());
  $this->travelBack();
 }
 public function test_rollbacks_opt_out_and_revoked_roles_do_not_send(): void {
  config(['workflow_mail.enabled'=>true]); Mail::fake(); $s=$this->person(); $hr=$this->role('hr_admin');$this->actingAs($hr);
  DB::beginTransaction(); \App\Support\MasterAudit::record($this->shift($s),'created'); DB::rollBack();
  $this->assertDatabaseCount('workflow_mail',0);$this->assertDatabaseCount('jobs',0);
  $shift=$this->shift($s);\App\Support\MasterAudit::record($shift,'created');
  $s['user']->update(['role'=>'executive']);
  (new SendWorkflowDigest($s['user']->id,'schedule'))->handle(app(WorkflowMail::class));
  Mail::assertNothingSent(); $this->assertDatabaseHas('workflow_mail',['status'=>'skipped']);
  config(['workflow_mail.enabled'=>false]);\App\Support\MasterAudit::record($shift,'created');$this->assertDatabaseCount('workflow_mail',1);
 }
 public function test_uncertain_notification_never_automatically_retries(): void {
  config(['workflow_mail.enabled'=>true]);$s=$this->person();$this->actingAs($this->role('hr_admin'));
  \App\Support\MasterAudit::record($this->shift($s),'created');
  Mail::shouldReceive('mailer')->with('workflow')->once()->andThrow(new \RuntimeException('private smtp error'));
  $job=new SendWorkflowDigest($s['user']->id,'schedule');$job->handle(app(WorkflowMail::class));$job->handle(app(WorkflowMail::class));
  $this->assertDatabaseHas('workflow_mail',['status'=>'uncertain']);
 }
 public function test_payroll_submission_notifies_leader_and_observer_then_decision_notifies_hr(): void {
  config(['workflow_mail.enabled'=>true]);$s=$this->person();$hr=$this->role('hr_admin');$exec=$this->role('executive');
  $m=app(\App\Domain\Payroll\PayrollManager::class);
  $p=$m->create($hr,['employee_id'=>$s['employee']->id,'period'=>'2026-10','lines'=>[['kind'=>'income','label'=>'Salary','amount'=>10000]]]);
  $m->transition($hr,$p,['action'=>'submit','version'=>$p->version]);
  $this->assertDatabaseHas('workflow_mail',['user_id'=>$s['lead']->id,'audience'=>'approver']);
  $this->assertDatabaseHas('workflow_mail',['user_id'=>$exec->id,'audience'=>'observer']);
  $p->refresh();$m->transition($s['lead'],$p,['action'=>'approve','version'=>$p->version]);
  $this->assertDatabaseHas('workflow_mail',['user_id'=>$hr->id,'topic'=>'payroll']);
  $this->assertDatabaseHas('workflow_mail',['user_id'=>$exec->id,'audience'=>'observer']);
 }
}
