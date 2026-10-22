<?php
namespace Tests\Feature;
use App\Domain\Scheduling\ScheduleManager;
use App\Domain\Workflows\WeekSummary;
use App\Models\{LeaveRequest, RosterDayMark, WeeklyTimesheet};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class LeaveWorkflowTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;
    protected function setUp(): void { parent::setUp(); $this->travelTo(CarbonImmutable::parse('2026-11-09 12:00','Asia/Jakarta')); }
    protected function tearDown(): void { $this->travelBack(); parent::tearDown(); }
    private function requestLeave(array $s, array $extra = []): LeaveRequest
    {
        $this->actingAs($s['user'])->post(route('leave.store'),$this->leavePayload($s,$extra))->assertRedirect()->assertSessionHasNoErrors();
        return LeaveRequest::query()->latest('id')->firstOrFail();
    }
    private function approveLeave(array $s, $leave): void
    {
        $this->leaveAction($s['lead'],$leave,'review')->assertRedirect()->assertSessionHasNoErrors();
        $this->leaveAction($this->role('executive'),$leave,'approve')->assertRedirect()->assertSessionHasNoErrors();
    }
    public function test_leave_approval_updates_planner_my_schedule_and_week_summary_without_deleting_shifts(): void
    {
        $s = $this->person(); $shift = $this->shift($s,'2026-11-16'); $leave = $this->requestLeave($s);
        $owner = $this->role('executive');
        $this->leaveAction($owner,$leave,'approve')->assertSessionHasErrors('workflow');
        $this->assertSame('scheduled',$shift->fresh()->status);
        $this->approveLeave($s,$leave);
        $this->assertSame('cancelled',$shift->fresh()->status);
        $this->assertDatabaseCount('shift_assignments',1);
        $this->assertDatabaseCount('workflow_events',3);
        $summary = app(WeekSummary::class)->build($s['employee']->id,$s['team']->id,'2026-11-16');
        $this->assertSame('Annual leave',$summary['rows'][0]['label']);
        $this->assertSame([], $summary['rows'][0]['flags']);
        $this->assertSame(0,collect($summary['rows'])->sum('minutes'));
        $this->actingAs($s['user'])->get(route('my.schedule',['week'=>'2026-11-16']))->assertOk()->assertSeeText('Approved leave')->assertSeeText('Annual leave');
        $this->actingAs($this->role('hr_admin'))->get(route('roster-planner.index',['month'=>'2026-11']))->assertOk()->assertSee('tone-leave')->assertSee(route('leave.show',$leave));
        $this->actingAs($s['user'])->get(route('leave.show',$leave))->assertOk()->assertSeeText('2 calendar days');
    }
    public function test_overlap_cross_employee_self_review_and_team_scope_are_enforced(): void
    {
        $s = $this->person(); $other = $this->person(2); $leave = $this->requestLeave($s);
        $this->post(route('leave.store'),$this->leavePayload($s,['date_from'=>'2026-11-17','date_to'=>'2026-11-18']))->assertSessionHasErrors('workflow');
        $this->post(route('leave.store'),$this->leavePayload($other))->assertForbidden();
        $this->actingAs($other['lead'])->get(route('leave.show',$leave))->assertForbidden();
        $this->leaveAction($other['lead'],$leave,'review')->assertForbidden();
        $this->get(route('leave.index'))->assertOk()->assertDontSeeText($s['employee']->full_name);
        $s['user']->update(['role'=>'team_lead']); $s['user']->leadTeams()->attach($s['team']);
        $this->leaveAction($s['user'],$leave,'review')->assertForbidden();
    }
    public function test_approved_leave_blocks_every_roster_edit_path(): void
    {
        $s = $this->person(); $shift = $this->shift($s,'2026-11-16'); $leave = $this->requestLeave($s); $this->approveLeave($s,$leave);
        $hr = $this->role('hr_admin'); $this->actingAs($hr);
        foreach (['CLEAR','OFF','ONCALL','SHIFT_'.$s['template']->id] as $code) {
            $this->post(route('roster-planner.save'),['employee_id'=>$s['employee']->id,'team'=>$s['team']->id,'month'=>'2026-11','work_date'=>'2026-11-16','code'=>$code])->assertSessionHasErrors('workflow');
        }
        $this->patch(route('shift-assignments.update',$shift),['employee_id'=>$s['employee']->id,'work_date'=>'2026-11-16','shift_template_id'=>$s['template']->id])->assertSessionHasErrors('workflow');
        $this->assertSame('cancelled',$shift->fresh()->status);
        $this->assertDatabaseCount('roster_day_marks',0);
    }
    public function test_approved_leave_cancellation_restores_original_shift_and_day_marks(): void
    {
        $s = $this->person(); $shift = $this->shift($s,'2026-11-16'); $hr = $this->role('hr_admin');
        RosterDayMark::query()->create(['employee_id'=>$s['employee']->id,'work_date'=>'2026-11-17','mark'=>'off','updated_by'=>$hr->id]);
        $leave = $this->requestLeave($s); $this->approveLeave($s,$leave);
        $this->leaveAction($s['user'],$leave,'cancel',['note'=>'Plans changed'])->assertForbidden();
        $this->leaveAction($hr,$leave,'cancel')->assertSessionHasErrors('workflow');
        $this->leaveAction($hr,$leave,'cancel',['note'=>'Plans changed, employee will work'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('scheduled',$shift->fresh()->status);
        $this->assertNull($shift->fresh()->cancelled_at);
        $this->assertDatabaseHas('roster_day_marks',['employee_id'=>$s['employee']->id,'mark'=>'off']);
        $this->assertSame('cancelled',$leave->fresh()->status);
    }
    public function test_approval_with_existing_attendance_rolls_back_all_schedule_changes(): void
    {
        $s = $this->person(); $first = $this->shift($s,'2026-11-16'); $second = $this->shift($s,'2026-11-17'); $this->attendance($second);
        $leave = $this->requestLeave($s); $this->leaveAction($s['lead'],$leave,'review')->assertRedirect()->assertSessionHasNoErrors();
        $this->leaveAction($this->role('executive'),$leave,'approve')->assertSessionHasErrors('workflow');
        $this->assertSame('reviewed',$leave->fresh()->status);
        $this->assertSame('scheduled',$first->fresh()->status);
        $this->assertSame('scheduled',$second->fresh()->status);
    }
    public function test_pending_withdrawal_rejection_and_stale_actions_do_not_change_roster(): void
    {
        $s = $this->person(); $shift = $this->shift($s,'2026-11-16'); $leave = $this->requestLeave($s);
        $this->leaveAction($s['lead'],$leave,'reject')->assertSessionHasErrors('workflow');
        $this->leaveAction($s['user'],$leave,'cancel',['note'=>'Wrong dates'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($s['lead'])->post(route('leave.transition',$leave),['version'=>1,'action'=>'review'])->assertSessionHasErrors('workflow');
        $this->assertSame('scheduled',$shift->fresh()->status);
        $new = $this->requestLeave($s);
        $this->leaveAction($s['lead'],$new,'reject',['note'=>'Coverage not available'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('rejected',$new->fresh()->status);
    }
    public function test_leave_cannot_change_an_approved_week_and_approval_rechecks_team_transfer(): void
    {
        $s = $this->person(); $this->attendance($this->shift($s));
        $this->actingAs($s['lead'])->post($this->weekUrl($s),$this->reviewPayload($s,'submit'))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->role('executive'))->post($this->weekUrl($s),$this->reviewPayload($s,'approve'))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($s['user'])->post(route('leave.store'),$this->leavePayload($s,['date_from'=>'2026-11-03','date_to'=>'2026-11-03','type'=>'sick']))->assertSessionHasErrors('workflow');
        $leave = $this->requestLeave($s); $this->leaveAction($s['lead'],$leave,'review')->assertRedirect()->assertSessionHasNoErrors();
        $other = $this->person(2); $s['employee']->currentMembership()->update(['ended_at'=>now()]);
        $s['employee']->memberships()->create(['team_id'=>$other['team']->id,'started_at'=>now()]);
        $this->leaveAction($this->role('executive'),$leave,'approve')->assertSessionHasErrors('workflow');
        $this->assertSame('reviewed',$leave->fresh()->status);
    }
    public function test_hr_can_request_on_behalf_and_range_limit_is_enforced(): void
    {
        $s = $this->person(); $hr = $this->role('hr_admin');
        $this->actingAs($hr)->get(route('leave.index'))->assertOk()->assertSeeText('Request leave');
        $this->post(route('leave.store'),$this->leavePayload($s,['date_to'=>'2027-05-01']))->assertSessionHasErrors('workflow');
        $this->post(route('leave.store'),$this->leavePayload($s))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($hr->id,LeaveRequest::query()->sole()->requested_by);
    }
    public function test_approved_leave_cannot_be_cancelled_after_covered_shift_starts(): void
    {
        $s = $this->person(); $shift = $this->shift($s,'2026-11-16'); $leave = $this->requestLeave($s); $this->approveLeave($s,$leave);
        $this->travelTo(CarbonImmutable::parse('2026-11-16 10:00','Asia/Jakarta'));
        $this->leaveAction($this->role('hr_admin'),$leave,'cancel',['note'=>'Too late'])->assertSessionHasErrors('workflow');
        $this->assertSame('cancelled',$shift->fresh()->status); $this->assertSame('approved',$leave->fresh()->status);
    }
}
