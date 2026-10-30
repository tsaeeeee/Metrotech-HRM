<?php
namespace Tests\Feature;
use App\Models\{AttendancePunch, LeaveRequest, WeeklyTimesheet};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class ExecutiveReviewTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;
    protected function setUp(): void { parent::setUp(); $this->travelTo(CarbonImmutable::parse('2026-11-09 12:00','Asia/Jakarta')); }
    protected function tearDown(): void { $this->travelBack(); parent::tearDown(); }
    public function test_employee_submission_routes_to_team_review_then_executive_inbox_and_history(): void
    {
        $s=$this->person(); $shift=$this->shift($s); $this->attendance($shift); $owner=$this->role('executive');
        $this->actingAs($s['user'])->get(route('approvals.index'))->assertForbidden();
        $this->get(route('timesheets.show',[$s['employee'],$s['team'],'week'=>'2026-11-02']))->assertOk()->assertSeeText('Submit week for review');
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'send_review'))->assertSessionHasNoErrors();
        $this->assertSame('submitted',WeeklyTimesheet::query()->sole()->status);
        $this->actingAs($s['lead'])->get(route('approvals.index'))->assertOk()->assertSeeText($s['employee']->full_name);
        $this->actingAs($owner)->get(route('approvals.index'))->assertOk()->assertDontSeeText($s['employee']->full_name);
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'approve'))->assertSessionHasErrors('workflow');
        $this->actingAs($s['lead'])->post($this->weekUrl($s),$this->reviewPayload($s,'submit'))->assertSessionHasNoErrors();
        $this->actingAs($owner)->get(route('approvals.index'))->assertOk()->assertSeeText($s['employee']->full_name);
        $this->get(route('dashboard.executive'))->assertOk()->assertSeeText('My Tasks')->assertSee('data-pending-tasks="1"', false);
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'approve'))->assertSessionHasNoErrors();
        $this->get(route('approvals.index'))->assertOk()->assertDontSeeText($s['employee']->full_name);
        $this->get(route('approvals.index',['tab'=>'history']))->assertOk()->assertSeeText($s['employee']->full_name);
    }
    public function test_employee_can_request_change_for_valid_attendance_without_mutating_punches(): void
    {
        $s=$this->person(); $session=$this->attendance($this->shift($s)); $original=AttendancePunch::query()->get()->map->getAttributes()->all();
        $change=$this->reviewPayload($s,'request_change',extra:['work_date'=>'2026-11-02','reason'=>'Work continued after recorded clock out','proposed_in'=>'2026-11-02T08:00','proposed_out'=>'2026-11-02T17:00']);
        $this->actingAs($s['user'])->post($this->weekUrl($s),[...$change,'reason'=>''])->assertSessionHasErrors('workflow');
        $this->post($this->weekUrl($s),$change)->assertSessionHasNoErrors();
        $sheet=WeeklyTimesheet::query()->sole(); $this->assertSame('returned',$sheet->status);
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'send_review'))->assertSessionHasNoErrors();
        $this->actingAs($s['lead'])->get(route('timesheets.show',[$s['employee'],$s['team'],'week'=>'2026-11-02']))->assertOk()->assertSeeText('Work continued after recorded clock out');
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'submit',extra:['note'=>'Verified work record']))->assertSessionHasNoErrors();
        $owner=$this->role('executive');
        $this->actingAs($owner)->get(route('approvals.index',['kind'=>'changes']))->assertOk()->assertSeeText($s['employee']->full_name);
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'approve'))->assertSessionHasNoErrors();
        $this->assertSame(540,$sheet->fresh()->snapshot[0]['correction']['minutes']);
        $this->assertSame(480,$session->fresh()->elapsed_minutes);
        $this->assertSame($original,AttendancePunch::query()->get()->map->getAttributes()->all());
        $this->actingAs($s['user'])->post($this->weekUrl($s),$this->reviewPayload($s,'request_change',extra:['work_date'=>'2026-11-02','reason'=>'Attempt change after approval']))->assertSessionHasErrors('workflow');
    }
    public function test_short_hours_return_cycle_survives_employee_resubmission_and_keeps_actual_hours(): void
    {
        $s=$this->person(); $this->attendance($this->shift($s),180);
        $this->actingAs($s['user'])->post($this->weekUrl($s),$this->reviewPayload($s,'send_review'))->assertSessionHasNoErrors();
        $this->actingAs($s['lead'])->post($this->weekUrl($s),$this->reviewPayload($s,'submit'))->assertSessionHasErrors('workflow');
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'return',extra:['dates'=>['2026-11-02'],'note'=>'Explain short hours']))->assertSessionHasNoErrors();
        $sheet=WeeklyTimesheet::query()->sole(); $cycle=$sheet->version;
        $this->actingAs($s['user'])->post($this->weekUrl($s),$this->reviewPayload($s,'send_review'))->assertSessionHasErrors('workflow');
        $this->post(route('timesheets.correct',$sheet),['version'=>$cycle,'work_date'=>'2026-11-02','reason'=>'Emergency leave after three hours'])->assertSessionHasNoErrors();
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'send_review'))->assertSessionHasNoErrors();
        $this->assertSame($cycle,$sheet->fresh()->correction_cycle);
        $this->actingAs($s['lead'])->post($this->weekUrl($s),$this->reviewPayload($s,'submit',extra:['note'=>'Accept documented exception with actual hours']))->assertSessionHasNoErrors();
        $this->actingAs($this->role('executive'))->post($this->weekUrl($s),$this->reviewPayload($s,'approve'))->assertSessionHasNoErrors();
        $this->assertSame(180,$sheet->fresh()->snapshot[0]['correction']['minutes']);
    }
    public function test_leave_appears_to_owner_only_after_review_and_cross_team_review_is_hidden(): void
    {
        $s=$this->person(); $other=$this->person(2); $owner=$this->role('executive');
        $this->actingAs($s['user'])->post(route('leave.store'),$this->leavePayload($s))->assertSessionHasNoErrors();
        $leave=LeaveRequest::query()->sole();
        $this->actingAs($other['lead'])->get(route('approvals.index'))->assertOk()->assertDontSeeText($s['employee']->full_name);
        $this->actingAs($owner)->get(route('approvals.index',['kind'=>'leave']))->assertOk()->assertDontSeeText($s['employee']->full_name);
        $this->leaveAction($s['lead'],$leave,'review')->assertSessionHasNoErrors();
        $this->actingAs($owner)->get(route('approvals.index',['kind'=>'leave']))->assertOk()->assertSeeText($s['employee']->full_name);
        $this->leaveAction($owner,$leave,'reject',['note'=>'Coverage unavailable'])->assertSessionHasNoErrors();
        $this->get(route('approvals.index',['tab'=>'history','kind'=>'leave']))->assertOk()->assertSeeText('Rejected');
    }
    public function test_submitted_week_is_frozen_and_employee_cannot_submit_another_person_or_self_approve(): void
    {
        $s=$this->person(); $other=$this->person(2); $this->attendance($this->shift($s));
        $this->actingAs($other['user'])->post($this->weekUrl($s),$this->reviewPayload($s,'send_review'))->assertForbidden();
        $this->actingAs($s['user'])->post($this->weekUrl($s),$this->reviewPayload($s,'send_review'))->assertSessionHasNoErrors();
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'submit'))->assertForbidden();
        $this->actingAs($this->role('hr_admin'))->post(route('roster-planner.save'),['employee_id'=>$s['employee']->id,'team'=>$s['team']->id,'month'=>'2026-11','work_date'=>'2026-11-02','code'=>'OFF'])->assertSessionHasErrors('workflow');
    }
}
