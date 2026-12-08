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

}
