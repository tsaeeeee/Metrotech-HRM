<?php
namespace Tests\Feature;

use App\Models\{LeaveRequest, WeeklyTimesheet};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class ExecutiveWorkspaceTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-09 12:00', 'Asia/Jakarta'));
    }
    protected function tearDown(): void { $this->travelBack(); parent::tearDown(); }

    public function test_executive_has_management_navigation_and_read_only_request_visibility(): void
    {
        $boss = $this->person(1);
        $boss['user']->update(['role'=>'executive']);
        $worker = $this->person(2);
        $this->attendance($this->shift($worker));
        $this->actingAs($worker['user'])->post(route('leave.store'), $this->leavePayload($worker))
            ->assertRedirect()->assertSessionHasNoErrors();
        $leave = LeaveRequest::query()->sole();

        $this->actingAs($boss['user']);
        $nav = view('partials.navigation', ['role'=>'executive'])->render();
        foreach (['Departments','Positions','Employees','Teams','Worksites','Task','Payroll','Shift Roster','Schedule','Attendance Records'] as $label) {
            $this->assertStringContainsString('<span>'.$label.'</span>', $nav);
        }
        foreach (['My Workspace','My Profile','My Attendance','My Schedule','User Access','<span>Timesheets</span>','<span>Leave</span>'] as $label) {
            $this->assertStringNotContainsString($label, $nav);
        }
        $this->preview('executive-dashboard', $this->get(route('dashboard.executive'))->assertOk()->getContent());
        $review = $this->get(route('approvals.index'))->assertOk()->assertSeeText($worker['employee']->full_name)
            ->assertSeeText('Pending Task')->assertDontSeeText('Weekly timesheet');
        $review->assertSeeText('Attendance Request')->assertDontSee('Task Review');
        $this->preview('executive-review', $review->getContent());
        $this->get(route('leave.index'))->assertOk()->assertDontSee('data-wf-open="leave-request"', false)
            ->assertDontSee('id="leave-request"', false)->assertDontSee('data-allowance=', false);
        $this->get(route('leave.show', $leave))->assertOk()->assertDontSeeText('Approve leave');
        $this->leaveAction($boss['user'], $leave, 'approve')->assertForbidden();
        $this->leaveAction($worker['lead'], $leave, 'approve')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('approved', $leave->fresh()->status);
        $this->actingAs($boss['user']);
        foreach (['access.index','employees.create','payroll.create','attendance.index','my.schedule'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        foreach (['hr_admin','employee','team_lead'] as $role) {
            $nav = view('partials.navigation', ['role'=>$role])->render();
            $this->assertStringNotContainsString('<span>Timesheets</span>', $nav);
            $this->assertStringContainsString('<span>Leave</span>', $nav);
        }
    }

    public function test_promoted_executive_cannot_use_old_personal_leave_or_timesheet_actions(): void
    {
        $s = $this->person();
        $this->attendance($this->shift($s));
        $this->actingAs($s['user'])->post(route('leave.store'), $this->leavePayload($s))
            ->assertRedirect()->assertSessionHasNoErrors();
        $leave = LeaveRequest::query()->sole();
        $s['user']->update(['role'=>'executive']);
        $this->actingAs($s['user']);
        $this->get(route('leave.show', $leave))->assertOk()->assertDontSeeText('Withdraw request')->assertDontSeeText('Approve leave');
        $this->post(route('leave.store'), $this->leavePayload($s))->assertForbidden();
        $this->get(route('leave.preview', $this->leavePayload($s)))->assertForbidden();
        $this->leaveAction($s['user'], $leave, 'cancel', ['note'=>'Personal withdrawal'])->assertForbidden();
        $this->leaveAction($s['user'], $leave, 'approve')->assertForbidden();
        $this->get('/timesheets')->assertNotFound();
        $this->assertSame('pending', $leave->fresh()->status);
        $this->assertDatabaseCount('timesheet_corrections', 0);
    }

    private function preview(string $name, string $html): void
    {
        $dir = getenv('PAYROLL_PREVIEW_DIR');
        if (!$dir) return;
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        $html = preg_replace_callback('~<link rel="stylesheet" href="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?">~', fn ($m) => '<style>'.file_get_contents(public_path('assets/'.$m[1])).'</style>', $html);
        $html = preg_replace_callback('~<script defer src="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?"></script>~', fn ($m) => '<script>'.file_get_contents(public_path('assets/'.$m[1])).'</script>', $html);
        $html = preg_replace_callback('~src="[^"]*/assets/([^"]+\.png)"~', fn ($m) => 'src="data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/'.$m[1]))).'"', $html);
        file_put_contents($dir.'/'.$name.'.html', $html);
    }
}
