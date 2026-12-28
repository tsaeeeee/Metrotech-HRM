<?php

namespace Tests\Feature;

use App\Domain\Attendance\AttendanceRules;
use App\Domain\Workflows\{AnnualLeave,PendingTasks};
use App\Models\{AttendanceCase,AttendanceSession,LeaveAllowance,LeaveRequest};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class CompanyPolicyTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;

    protected function setUp(): void
    {
        parent::setUp(); config(['company_policy.enabled'=>true]);
        $this->travelTo(CarbonImmutable::parse('2026-11-09 09:00','Asia/Jakarta'));
    }

    public function test_calendar_entitlement_requires_evaluation_and_no_unapproved_carryover(): void
    {
        $s=$this->person(); $e=$s['employee']; $e->update(['employment_started_on'=>'2026-11-10']);
        $annual=app(AnnualLeave::class);
        $this->assertNull($annual->allowance($e,'2026-11-09'));
        $this->assertEquals(12,$annual->allowance($e,'2026-11-10')->entitlement);
        $payload=['employee_id'=>$e->id,'period_from'=>'2026-01-01','period_to'=>'2026-12-31','entitlement'=>15,'carryover'=>0,
            'opening_used'=>0,'reason'=>'Annual evaluation','version'=>0];
        $this->actingAs($this->role('hr_admin'))->post(route('leave.allowance'),$payload)->assertSessionHasErrors('workflow');
        $this->post(route('leave.allowance'),[...$payload,'evaluation_ref'=>'EV-01','carryover'=>2])->assertSessionHasErrors('workflow');
        $this->post(route('leave.allowance'),[...$payload,'evaluation_ref'=>'EV-01'])->assertSessionHasNoErrors();
        $this->assertEquals(15,$annual->allowance($e,'2026-11-16')->entitlement);
        $this->assertEquals(12,$annual->allowance($e,'2027-01-01')->entitlement);
        $this->assertEquals(0,$annual->allowance($e,'2027-01-01')->carryover);
        $this->assertSame(1,LeaveAllowance::count());
    }

    public function test_notice_and_delegated_single_approval(): void
    {
        $s=$this->person(); $other=$this->person(2); $boss=$this->role('executive');
        $s['employee']->update(['employment_started_on'=>'2024-01-01']); $s['team']->update(['group_leader_id'=>$other['user']->id]);
        foreach (['2026-11-15','2026-11-16'] as $day) $this->shift($s,$day);
        $payload=$this->leavePayload($s,['type'=>'annual','date_from'=>'2026-11-15','date_to'=>'2026-11-15']);
        $this->actingAs($s['user'])->post(route('leave.store'),$payload)->assertSessionHasErrors('workflow');
        $this->post(route('leave.store'),[...$payload,'date_from'=>'2026-11-16','date_to'=>'2026-11-16'])->assertSessionHasNoErrors();
        $leave=LeaveRequest::firstOrFail();
        $this->leaveAction($this->role('hr_admin'),$leave,'approve')->assertForbidden();
        $this->standby($s,['2026-11-16']);
        $this->leaveAction($boss,$leave,'approve')->assertForbidden();
        $tasks=app(PendingTasks::class);
        $this->assertSame(0,$tasks->summary($boss)['counts']['leave']);
        $this->assertSame(1,$tasks->summary($other['user'])['counts']['leave']);
        $s['team']->update(['group_leader_id'=>$s['lead']->id]);
        $this->leaveAction($other['user'],$leave,'approve')->assertForbidden();
        $this->assertTrue(\App\Domain\Workflows\WorkflowAccess::decide($s['lead'],$s['employee']->id,$s['team']->id));
        $s['team']->update(['group_leader_id'=>$other['user']->id]);
        $this->leaveAction($other['user'],$leave,'approve')->assertSessionHasNoErrors();
        $this->assertSame('approved',$leave->fresh()->status);
        $this->leaveAction($other['user'],$leave,'cancel',['note'=>'Direct withdrawal'])->assertForbidden();
        $this->actingAs($s['user'])->post(route('leave.cancellation',$leave),['reason'=>'Travel cancelled'])->assertSessionHasNoErrors();
        $c=AttendanceCase::where('leave_request_id',$leave->id)->firstOrFail();
        $this->assertSame('approved',$leave->fresh()->status);
        $this->actingAs($other['user'])->post(route('attendance.cases.decide',$c),['action'=>'approve'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled',$leave->fresh()->status);
    }

    public function test_only_the_sole_original_lead_can_review_own_missing_checkout_and_executive_can_trace_it(): void
    {
        $s = $this->person();
        $lead = $s['user'];
        $lead->update(['role'=>'team_lead']);
        $lead->leadTeams()->attach($s['team']);
        $s['lead']->leadTeams()->detach($s['team']);
        $shift = $this->shift($s);
        $session = AttendanceSession::create(['employee_id'=>$s['employee']->id,'team_id'=>$s['team']->id,
            'shift_assignment_id'=>$shift->id,'policy_type'=>'mobile','work_date'=>'2026-11-02','timezone'=>'Asia/Jakarta',
            'status'=>'open','clock_in_at_utc'=>$shift->starts_at_utc]);
        $this->actingAs($lead)->post(route('attendance.cases.store'), [
            'employee_id'=>$s['employee']->id,'kind'=>'missing_out','work_date'=>'2026-11-02',
            'reason'=>'Phone discharged','claimed_out'=>'2026-11-02T17:00','unpaid_break_minutes'=>60,
        ])->assertSessionHasNoErrors();
        $case = AttendanceCase::sole();
        $this->assertSame('pending', $case->status);
        $this->assertSame('open', $session->fresh()->status);
        $tasks = app(PendingTasks::class);
        $this->assertSame(1, $tasks->summary($lead)['counts']['attendance']);
        $this->assertFalse(\App\Domain\Workflows\WorkflowAccess::decideAttendance($lead,
            (clone $case)->fill(['kind'=>'missing_in'])));
        $decide = route('attendance.cases.decide', $case);
        $s['lead']->leadTeams()->attach($s['team']);
        $this->assertSame(0, $tasks->summary($lead)['counts']['attendance']);
        $this->assertSame(1, $tasks->summary($s['lead'])['counts']['attendance']);
        $this->post($decide, ['action'=>'approve'])->assertForbidden();
        $s['lead']->leadTeams()->detach($s['team']);
        $this->post($decide, ['action'=>'approve'])->assertSessionHasNoErrors();
        $this->assertSame('corrected', $session->fresh()->status);
        $this->assertSame($lead->id, $case->fresh()->decided_by);
        $this->assertSame(2, $case->history()->count());
        $this->post($decide, ['action'=>'approve'])->assertForbidden();
        $this->actingAs($this->role('executive'))->get(route('approvals.index', ['tab'=>'history']))
            ->assertOk()->assertSeeText('Self-approved · Sole Team Lead');
    }

    public function test_recorded_minutes_and_csv_observe_local_day_active_filters_and_team_scope(): void
    {
        $s = $this->person();
        $other = $this->person(2);
        $s['employee']->update(['full_name'=>'=SheetFormula']);
        $this->attendance($this->shift($s,'2026-11-03','00:30','09:00'),560);
        $this->attendance($this->shift($s,'2026-10-26'),515);
        $this->attendance($this->shift($other,'2026-11-03'),660);
        $admin = $this->role('hr_admin');
        $this->actingAs($admin)->get(route('dashboard.hr',['metric'=>'minutes']))
            ->assertOk()->assertSeeText('Recorded minutes')->assertSee('data-series-toggle')
            ->assertViewHas('minuteSeries', fn ($series) => collect($series)->pluck('daily','number')->all() === [
                'WF1'=>['2026-11-03'=>560], 'WF2'=>['2026-11-03'=>660],
            ]);
        $filters = ['week'=>'2026-11-05','employee_id'=>$s['employee']->id];
        $this->get(route('attendance.review',$filters))->assertOk()->assertSeeText('Export CSV');
        $csv = $this->get(route('attendance.review',$filters+['export'=>'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=SheetFormula",$csv);
        $this->assertStringContainsString('2026-11-03 00:30',$csv);
        $this->assertStringContainsString(',560,',$csv);
        $this->assertStringNotContainsString('WF2',$csv);
        $this->assertStringNotContainsString('2026-10-26',$csv);
        $this->assertStringNotContainsString('private/test.jpg',$csv);
        $url = route('attendance.review',['export'=>'csv']);
        $this->actingAs($s['user'])->get($url)->assertForbidden();
        $team = $this->actingAs($s['lead'])->get($url)->assertOk()->streamedContent();
        $this->assertStringContainsString('WF1',$team);
        $this->assertStringNotContainsString('WF2',$team);
    }

    public function test_missing_checkout_preserves_punch_evidence_and_releases_open_session(): void
    {
        $s=$this->person(); $gl=$this->role('executive'); $s['team']->update(['group_leader_id'=>$gl->id]);
        config(['workflow_mail.enabled'=>true]);
        \Illuminate\Support\Facades\Mail::fake();
        $shift=$this->shift($s); $session=AttendanceSession::create(['employee_id'=>$s['employee']->id,'team_id'=>$s['team']->id,
            'shift_assignment_id'=>$shift->id,'policy_type'=>'mobile','work_date'=>'2026-11-02','timezone'=>'Asia/Jakarta',
            'status'=>'open','clock_in_at_utc'=>$shift->starts_at_utc]);
        $this->actingAs($s['user'])->post(route('attendance.cases.store'),['employee_id'=>$s['employee']->id,'kind'=>'missing_out',
            'work_date'=>'2026-11-02','reason'=>'Device ran out of power','claimed_out'=>'2026-11-02T23:00','unpaid_break_minutes'=>60])->assertSessionHasNoErrors();
        $case=AttendanceCase::firstOrFail();
        $this->assertDatabaseHas('workflow_mail',['source'=>'attendance','record_id'=>$case->id,'user_id'=>$s['lead']->id,'audience'=>'approver']);
        (new \App\Jobs\SendWorkflowDigest($s['lead']->id,'approvals'))->handle(app(\App\Domain\Notifications\WorkflowMail::class));
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\WorkflowDigest::class,function($mail) use ($s) {
            $mail->build(); return $mail->hasTo($s['lead']->email) && $mail->hasFrom('noreply@metrotech.id');
        });
        $this->actingAs($gl)->post(route('attendance.cases.decide',$case),['action'=>'approve'])->assertForbidden();
        $this->assertSame(0,app(PendingTasks::class)->summary($gl)['counts']['attendance']);
        $this->actingAs($s['lead'])->post(route('attendance.cases.decide',$case),['action'=>'approve'])->assertRedirect()->assertSessionHasNoErrors();
        $session->refresh();
        $this->assertEquals(840,$session->effective_minutes); $this->assertNull($session->clock_out_at_utc);
        $this->assertSame('corrected',$session->status); $this->assertSame(0,$session->punches()->count());
        $this->actingAs($gl)->get(route('reports.policy',['month'=>'2026-11']))->assertOk()->assertSeeText($s['employee']->full_name);
        $this->actingAs($s['user'])->get(route('reports.policy'))->assertForbidden();
    }

    public function test_roster_change_preserves_the_published_day_until_leader_approval(): void
    {
        $s=$this->person(); $gl=$this->role('executive'); $admin=$this->role('hr_admin');
        $s['team']->update(['group_leader_id'=>$gl->id]);
        $this->assertFalse(\App\Domain\Workflows\WorkflowAccess::decide($gl,$s['employee']->id));
        $d=['employee_id'=>$s['employee']->id,'team'=>$s['team']->id,'month'=>'2026-11','work_date'=>'2026-11-16'];
        $this->actingAs($admin)->post(route('roster-planner.save'),$d+['code'=>'SHIFT_'.$s['template']->id])->assertSessionHasNoErrors();
        $this->post(route('roster-planner.save'),$d+['code'=>'OFF'])->assertSessionHasNoErrors();
        $c=AttendanceCase::where('kind','schedule')->firstOrFail();
        $this->assertDatabaseHas('shift_assignments',['employee_id'=>$s['employee']->id,'status'=>'scheduled']);
        $this->actingAs($gl)->post(route('attendance.cases.decide',$c),['action'=>'approve'])->assertForbidden();
        $this->assertDatabaseCount('roster_day_marks',0);
        $this->actingAs($s['lead'])->post(route('attendance.cases.decide',$c),['action'=>'approve'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('roster_day_marks',['employee_id'=>$s['employee']->id,'mark'=>'off']);
        $this->assertDatabaseHas('shift_assignments',['employee_id'=>$s['employee']->id,'status'=>'cancelled']);
    }

    public function test_radius_compares_unrounded_distance_and_mobile_has_no_geofence(): void
    {
        $site=['latitude'=>0,'longitude'=>0,'is_active'=>true,'geofence_radius_m'=>150,'max_accuracy_m'=>50];
        $this->assertSame(30, AttendanceRules::checkLocation('ms',0,rad2deg(29.9/6371000),10,$site,radiusCap:30));
        $this->assertNull(AttendanceRules::checkLocation('mobile',2,3,15,null,radiusCap:30));
        $this->expectException(\DomainException::class);
        AttendanceRules::checkLocation('ms',0,rad2deg(30.1/6371000),10,$site,radiusCap:30);
    }
}
