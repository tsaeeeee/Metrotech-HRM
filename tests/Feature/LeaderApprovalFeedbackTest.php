<?php
namespace Tests\Feature;

use App\Domain\Payroll\PayrollManager;
use App\Domain\Workflows\{LeaveCoverage, PendingTasks, WorkflowAccess};
use App\Domain\Notifications\WorkflowMail;
use App\Jobs\SendWorkflowDigest;
use App\Models\{AttendanceCase, Employee, LeaveRequest, LeaveBackup, PayrollEntry, RosterDayMark, User};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Queue};
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class LeaderApprovalFeedbackTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;
    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-09 09:00','Asia/Jakarta'));
        config(['company_policy.enabled'=>true,'workflow_mail.enabled'=>true]);
        Queue::fake();
    }
    private function colleague(array $s,int $id=2): array {
        $other=$this->person($id);
        $other['employee']->currentMembership()->update(['team_id'=>$s['team']->id]);
        $other['team']=$s['team'];
        return $other;
    }
    private function leave(array $s,$actor=null): LeaveRequest {
        $this->actingAs($actor ?? $s['user'])->post(route('leave.store'),$this->leavePayload($s,['date_to'=>'2026-11-16']))->assertSessionHasNoErrors();
        return LeaveRequest::latest('id')->firstOrFail();
    }
    private function pay($actor,$entry,string $action,array $extra=[]){
        return $this->actingAs($actor)->post(route('payroll.transition',$entry),['action'=>$action,'version'=>$entry->fresh()->version,...$extra]);
    }
    public function test_either_assigned_leader_can_directly_approve_and_executive_monitors_from_submission(): void {
        foreach ([true,false] as $policy) {
            config(['company_policy.enabled'=>$policy]);
            $s=$this->person($policy ? 1 : 2); $hr=$this->role('hr_admin'); $boss=$this->role('executive');
            $gl=$this->role('employee'); $s['team']->update(['group_leader_id'=>$gl->id]);
            $leave=$this->leave($s,$hr);
            $this->assertTrue(WorkflowAccess::decide($s['lead'],$s['employee']->id,$s['team']->id,null,$hr->id));
            $this->assertTrue(WorkflowAccess::decide($gl,$s['employee']->id,$s['team']->id,null,$hr->id));
            $this->actingAs($boss)->get(route('approvals.index'))->assertOk()->assertSeeText($s['employee']->full_name)->assertSeeText('All requests');
            $this->get(route('leave.show',$leave))->assertOk()->assertDontSee('value="approve"',false)->assertDontSee('value="reject"',false);
            $this->leaveAction($boss,$leave,'approve',['basis_verified'=>1])->assertForbidden();
            $this->leaveAction($hr,$leave,'approve',['basis_verified'=>1])->assertForbidden();
            $this->assertSame(1,app(PendingTasks::class)->summary($s['lead'])['counts']['leave']);
            $this->assertSame(0,app(PendingTasks::class)->summary($boss)['total']);
            $this->leaveAction($gl,$leave,'approve',['basis_verified'=>1])->assertSessionHasNoErrors();
            $this->assertSame('approved',$leave->fresh()->status);
            $this->assertSame($gl->id,$leave->fresh()->decided_by);
            $this->assertDatabaseHas('workflow_mail',['user_id'=>$boss->id,'source'=>'leave','action'=>'requested','audience'=>'observer']);
            $this->assertDatabaseHas('workflow_mail',['user_id'=>$boss->id,'source'=>'leave','action'=>'approve','audience'=>'observer']);
        }
    }
    public function test_requester_owner_inactive_and_unassigned_leaders_cannot_approve(): void {
        $s=$this->person(); $stranger=$this->person(2); $leave=$this->leave($s);
        $s['team']->update(['group_leader_id'=>$s['user']->id]);
        foreach ([$s['user'],$stranger['lead'],$this->role('executive')] as $actor) $this->leaveAction($actor,$leave,'approve',['basis_verified'=>1])->assertForbidden();
        $s['lead']->update(['is_active'=>false]);
        $this->leaveAction($s['lead'],$leave,'approve',['basis_verified'=>1])->assertForbidden();
        $hr=$this->role('hr_admin'); $s['team']->update(['group_leader_id'=>$hr->id]);
        $leave->update(['requested_by'=>$hr->id]);
        $this->leaveAction($hr,$leave,'approve',['basis_verified'=>1])->assertForbidden();
    }
    public function test_hr_nominates_backup_then_leader_confirms_leave_and_standby_atomically(): void {
        $s=$this->person(); $backup=$this->colleague($s); $hr=$this->role('hr_admin');
        $shift=$this->shift($s,'2026-11-16');
        RosterDayMark::create(['employee_id'=>$backup['employee']->id,'work_date'=>'2026-11-16','mark'=>'off']);
        $leave=$this->leave($s);
        $this->actingAs($hr)->get(route('leave.show',$leave))->assertOk()->assertSeeText('Nominate backup')->assertSeeText($backup['employee']->full_name);
        $this->actingAs($s['lead'])->get(route('leave.show',$leave))->assertOk()->assertDontSeeText('Nominate backup')->assertSeeText('Approval is blocked');
        $this->leaveAction($s['lead'],$leave,'approve',['basis_verified'=>1])->assertSessionHasErrors('workflow');
        $this->assertSame('scheduled',$shift->fresh()->status);
        $data=['version'=>$leave->fresh()->version,'work_date'=>'2026-11-16','employee_id'=>$backup['employee']->id];
        $this->actingAs($s['lead'])->post(route('leave.backup',$leave),$data)->assertForbidden();
        $this->actingAs($hr)->post(route('leave.backup',$leave),$data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('roster_day_marks',['employee_id'=>$backup['employee']->id,'mark'=>'off']);
        $this->leaveAction($s['lead'],$leave,'approve',['basis_verified'=>1])->assertSessionHasNoErrors();
        $this->assertSame('approved',$leave->fresh()->status);
        $this->assertSame('cancelled',$shift->fresh()->status);
        $this->assertDatabaseHas('roster_day_marks',['employee_id'=>$backup['employee']->id,'mark'=>'oncall']);
        $this->assertDatabaseHas('workflow_mail',['user_id'=>$backup['user']->id,'source'=>'schedule','status'=>'pending']);
    }
    public function test_existing_coverage_needs_no_backup_but_pending_leave_or_changed_backup_blocks(): void {
        $s=$this->person(); $other=$this->colleague($s); $backup=$this->colleague($s,3);
        $this->shift($s,'2026-11-16'); $this->shift($other,'2026-11-16');
        $leave=$this->leave($s);
        $this->assertSame([],app(LeaveCoverage::class)->inspect($leave)['gaps']);
        $this->leave($other);
        $this->assertCount(1,app(LeaveCoverage::class)->inspect($leave)['gaps']);
        $this->actingAs($this->role('hr_admin'))->post(route('leave.backup',$leave),['version'=>$leave->fresh()->version,'work_date'=>'2026-11-16','employee_id'=>$backup['employee']->id])->assertSessionHasNoErrors();
        $this->leave($backup);
        $this->leaveAction($s['lead'],$leave,'approve',['basis_verified'=>1])->assertSessionHasErrors('workflow');
        $this->assertSame('pending',$leave->fresh()->status);
    }
    public function test_days_without_required_shift_do_not_need_backup_and_cancel_restores_roster(): void {
        $s=$this->person(); $leave=$this->leave($s);
        $this->assertSame([],app(LeaveCoverage::class)->inspect($leave)['days']);
        $this->leaveAction($s['lead'],$leave,'approve',['basis_verified'=>1])->assertSessionHasNoErrors();
        $this->actingAs($s['user'])->post(route('leave.cancellation',$leave),['reason'=>'Plans changed'])->assertSessionHasNoErrors();
        $case=AttendanceCase::firstOrFail();
        $this->actingAs($s['lead'])->post(route('attendance.cases.decide',$case),['action'=>'approve'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled',$leave->fresh()->status);
    }
    public function test_hr_attendance_request_notifies_leaders_and_observer_and_has_single_decision(): void {
        $s=$this->person(); $shift=$this->shift($s); $session=$this->attendance($shift,360);
        $hr=$this->role('hr_admin'); $boss=$this->role('executive');
        $this->actingAs($hr)->post(route('attendance.cases.store'),['employee_id'=>$s['employee']->id,'kind'=>'hours','work_date'=>'2026-11-02','reason'=>'Approved client travel'])->assertSessionHasNoErrors();
        $case=AttendanceCase::firstOrFail();
        $this->assertDatabaseHas('workflow_mail',['user_id'=>$s['lead']->id,'source'=>'attendance','audience'=>'approver']);
        $this->assertDatabaseHas('workflow_mail',['user_id'=>$boss->id,'source'=>'attendance','audience'=>'observer']);
        $this->actingAs($boss)->get(route('attendance.cases',['case'=>$case->id]))->assertOk()->assertSeeText('Approved client travel')->assertDontSee('value="approve"',false);
        $this->post(route('attendance.cases.decide',$case),['action'=>'approve'])->assertForbidden();
        $this->actingAs($s['lead'])->post(route('attendance.cases.decide',$case),['action'=>'approve'])->assertSessionHasNoErrors();
        $this->assertSame('approved',$case->fresh()->status);
        $this->assertSame('insufficient_hours',$session->fresh()->status);
    }
    public function test_payroll_requires_assigned_leader_and_keeps_executive_read_only(): void {
        $s=$this->person(); $stranger=$this->person(2); $hr=$this->role('hr_admin'); $boss=$this->role('executive');
        $entry=app(PayrollManager::class)->create($hr,['employee_id'=>$s['employee']->id,'period'=>'2026-10','lines'=>[['kind'=>'income','label'=>'Salary','amount'=>7000000]]]);
        $this->actingAs($s['lead'])->get(route('payroll.show',$entry))->assertNotFound();
        $this->pay($hr,$entry,'submit')->assertSessionHasNoErrors();
        $this->actingAs($s['lead'])->get(route('payroll.show',$entry))->assertOk()->assertSeeText('Approve payroll');
        $this->actingAs($stranger['lead'])->get(route('payroll.show',$entry))->assertNotFound();
        $this->pay($stranger['lead'],$entry,'approve')->assertForbidden();
        $this->actingAs($boss)->get(route('payroll.show',$entry))->assertOk()->assertDontSeeText('Approve payroll');
        $this->pay($boss,$entry,'approve')->assertForbidden();
        $this->assertSame(1,app(PendingTasks::class)->summary($s['lead'])['counts']['payroll']);
        $this->pay($s['lead'],$entry,'approve')->assertSessionHasNoErrors();
        $this->pay($hr,$entry,'paid',['payment_date'=>'2026-11-09','payment_reference'=>'TEST','payment_confirmed'=>1])->assertSessionHasNoErrors();
        $this->assertSame('paid',$entry->fresh()->status);
        $this->assertDatabaseHas('workflow_mail',['user_id'=>$boss->id,'source'=>'payroll','action'=>'submit','audience'=>'observer']);
        $this->assertDatabaseHas('workflow_mail',['user_id'=>$boss->id,'source'=>'payroll','action'=>'approve','audience'=>'observer']);
    }
    public function test_notifications_do_not_scan_unrelated_accounts_and_batch_one_job_per_topic(): void {
        $s=$this->person(); $hr=$this->role('hr_admin');
        User::factory()->count(100)->create(['role'=>'employee','is_active'=>true]);
        DB::enableQueryLog(); $this->leave($s,$hr); $queries=DB::getQueryLog(); DB::disableQueryLog();
        $this->assertLessThan(85,count($queries),'Notification work must not grow with every unrelated user.');
        Queue::assertPushed(SendWorkflowDigest::class,1);
    }
    public function test_stale_backup_roster_and_cross_team_nomination_are_rejected(): void {
        $s=$this->person(); $backup=$this->colleague($s); $other=$this->person(3); $hr=$this->role('hr_admin');
        $this->shift($s,'2026-11-16'); $leave=$this->leave($s);
        $data=['version'=>$leave->fresh()->version,'work_date'=>'2026-11-16','employee_id'=>$other['employee']->id];
        $this->actingAs($hr)->post(route('leave.backup',$leave),$data)->assertSessionHasErrors('workflow');
        $this->post(route('leave.backup',$leave),[...$data,'employee_id'=>$backup['employee']->id])->assertSessionHasNoErrors();
        RosterDayMark::create(['employee_id'=>$backup['employee']->id,'work_date'=>'2026-11-16','mark'=>'off']);
        $this->leaveAction($s['lead'],$leave,'approve')->assertSessionHasErrors('workflow');
        $this->assertSame('pending',$leave->fresh()->status);
        $this->assertDatabaseHas('roster_day_marks',['employee_id'=>$backup['employee']->id,'mark'=>'off']);
    }
    public function test_last_standby_cannot_leave_after_covering_another_approved_leave(): void {
        $s=$this->person(); $backup=$this->colleague($s); $hr=$this->role('hr_admin');
        $this->shift($s,'2026-11-16'); $leave=$this->leave($s);
        $this->actingAs($hr)->post(route('leave.backup',$leave),['version'=>$leave->version,'work_date'=>'2026-11-16','employee_id'=>$backup['employee']->id])->assertSessionHasNoErrors();
        $this->leaveAction($s['lead'],$leave,'approve')->assertRedirect()->assertSessionHasNoErrors();
        $second=$this->leave($backup);
        $this->assertCount(1,app(LeaveCoverage::class)->inspect($second)['gaps']);
        $this->leaveAction($s['lead'],$second,'approve')->assertSessionHasErrors('workflow');
        $this->assertSame('pending',$second->fresh()->status);
    }

    public function test_executive_can_read_supporting_evidence_but_cannot_decide_the_request(): void {
        \Illuminate\Support\Facades\Storage::fake('local');
        $s=$this->person(); $other=$this->person(2); $boss=$this->role('executive');
        $this->actingAs($s['user'])->post(route('leave.store'),$this->leavePayload($s,[
            'type'=>'sick','date_to'=>'2026-11-16','document'=>\Illuminate\Http\UploadedFile::fake()->image('certificate.png')]))->assertSessionHasNoErrors();
        $leave=LeaveRequest::sole();
        $this->actingAs($boss)->get(route('leave.show',$leave))->assertOk()->assertSeeText('Download supporting document')->assertDontSee('value="approve"',false);
        $this->get(route('leave.document',$leave))->assertOk()->assertHeader('Cache-Control','no-store, private');
        $this->leaveAction($boss,$leave,'approve',['basis_verified'=>1])->assertForbidden();
        $this->actingAs($other['lead'])->get(route('leave.document',$leave))->assertForbidden();
    }

}
