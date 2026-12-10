<?php

namespace Tests\Feature;

use App\Domain\Payroll\PayrollManager;
use App\Domain\Workflows\PendingTasks;
use App\Models\{LeaveRequest, PayrollEntry, User, WeeklyTimesheet};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class PendingTasksTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-30 12:00', 'Asia/Jakarta'));
        config(['workflow_mail.enabled'=>false, 'payroll.email_enabled'=>true]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function payroll(array $s, User $hr, string $period = '2026-11'): PayrollEntry
    {
        return app(PayrollManager::class)->create($hr, ['employee_id'=>$s['employee']->id, 'period'=>$period,
            'lines'=>[['kind'=>'income', 'label'=>'Private salary label', 'amount'=>9876543]]]);
    }

    private function move(User $actor, PayrollEntry $entry, string $action, array $extra = []): void
    {
        app(PayrollManager::class)->transition($actor, $entry->refresh(),
            ['version'=>$entry->version, 'action'=>$action, ...$extra]);
    }

    private function total(User $user): int
    {
        return app(PendingTasks::class)->summary($user)['total'];
    }

    private function week(array $s, string $status, string $date = '2026-10-19'): WeeklyTimesheet
    {
        return WeeklyTimesheet::create(['employee_id'=>$s['employee']->id, 'team_id'=>$s['team']->id,
            'week_start'=>$date, 'status'=>$status, 'snapshot'=>[], 'source_hash'=>str_repeat('a',64),
            'version'=>1, 'correction_cycle'=>1, 'returned_dates'=>[$date]]);
    }

    private function leave(array $s, string $status): LeaveRequest
    {
        return LeaveRequest::create(['employee_id'=>$s['employee']->id, 'team_id'=>$s['team']->id,
            'type'=>'permission', 'date_from'=>'2026-11-16', 'date_to'=>'2026-11-17',
            'reason'=>'Test leave', 'status'=>$status, 'requested_by'=>$s['user']->id, 'version'=>1]);
    }

    public function test_payroll_task_moves_between_roles_across_periods_and_delivery_states(): void
    {
        $s=$this->person(); $hr=$this->role('hr_admin'); $exec=$this->role('executive');
        $entry=$this->payroll($s,$hr);
        $this->assertSame(1,$this->total($hr));
        $this->assertSame(0,$this->total($exec));
        $this->move($hr,$entry,'submit');
        $this->assertSame(0,$this->total($hr));
        $this->assertSame(0,$this->total($exec));
        $this->actingAs($exec)->get(route('approvals.index',['kind'=>'payroll']))->assertOk()
            ->assertSeeText('November 2026')->assertSee(route('payroll.show',$entry),false)
            ->assertDontSee('Private salary label')->assertDontSee('9876543');
        $this->get(route('dashboard.executive'))->assertOk()->assertSee('data-pending-tasks="0"',false)
            ->assertDontSee('nav-task-count',false);
        $this->assertSame(1,$this->total($s['lead']));

        $this->move($s['lead'],$entry,'approve');
        $this->assertSame(0,$this->total($exec));
        $this->actingAs($hr)->get(route('approvals.index'))->assertOk()->assertSeeText('Confirm payment');
        $this->get(route('dashboard.hr'))->assertOk()->assertSee('data-pending-tasks="1"',false);
        $this->move($hr,$entry,'paid',['payment_date'=>'2026-10-30','payment_reference'=>'TEST']);
        $this->assertSame(1,$this->total($hr));
        $this->get(route('approvals.index'))->assertOk()->assertSeeText('Send payslip')
            ->assertDontSee($entry->fresh()->payload['pdf_password'],false);
        foreach (['queued'=>0, 'sending'=>0, 'uncertain'=>1, 'sent'=>0] as $state=>$expected) {
            $entry->update(['delivery_status'=>$state,'delivery_started_at'=>now()]);
            $this->assertSame($expected,$this->total($hr),$state);
        }
        $entry->update(['delivery_status'=>'sending','delivery_started_at'=>now()->subMinutes(6)]);
        $this->assertSame(1,$this->total($hr));
        $this->get(route('approvals.index'))->assertOk()->assertSeeText('Check email delivery');
        $entry->update(['delivery_status'=>'sent']);
        $this->get(route('dashboard.hr'))->assertOk()->assertSee('data-pending-tasks="0"',false)
            ->assertDontSee('nav-task-count',false)->assertSeeText('You’re all caught up');
    }

    public function test_review_counts_respect_team_ownership_and_approval_stage(): void
    {
        $a=$this->person(); $b=$this->person(2); $hr=$this->role('hr_admin'); $exec=$this->role('executive');
        $leaveA=$this->leave($a,'pending'); $this->leave($b,'reviewed');
        $weekA=$this->week($a,'submitted'); $this->week($b,'pending');
        $this->assertSame(['leave'=>1,'attendance'=>0,'payroll'=>0],app(PendingTasks::class)->summary($a['lead'])['counts']);
        $this->assertSame(1,$this->total($b['lead']));
        $this->assertSame(0,$this->total($hr));
        $this->assertSame(0,$this->total($exec));
        $this->assertSame(0,$this->total($a['user']));
        $this->actingAs($a['lead'])->get(route('approvals.index'))->assertOk()
            ->assertSeeText($a['employee']->full_name)->assertDontSeeText($b['employee']->full_name);
        $a['user']->update(['role'=>'team_lead']);
        $a['user']->leadTeams()->attach($a['team']);
        $this->assertSame(0,$this->total($a['user']));
        $leaveA->update(['status'=>'reviewed']); $weekA->update(['status'=>'pending']);
        $this->assertSame(1,$this->total($a['lead']));
        $this->assertSame(0,$this->total($exec));
        $this->actingAs($exec)->get(route('approvals.index',['kind'=>'leave']))->assertOk()->assertViewHas('items',fn($items)=>$items->total()===2);
    }

    public function test_retired_weeks_are_not_personal_tasks(): void
    {
        $a=$this->person(); $b=$this->person(2);
        $returned=$this->week($a,'returned'); $reopened=$this->week($a,'reopened','2026-10-12');
        $this->week($a,'submitted','2026-10-05'); $this->week($b,'returned');
        $this->payroll($b,$this->role('hr_admin'));
        $this->assertSame(0,$this->total($a['user']));
        $this->actingAs($a['user'])->get(route('tasks.index'))->assertOk()
            ->assertDontSeeText('Correct / resubmit week')->assertSeeText('No tasks awaiting your action.')
            ->assertDontSeeText($b['employee']->full_name)->assertDontSeeText('Private salary label');
        $this->get(route('approvals.index'))->assertForbidden();
        $this->get(route('tasks.index',['kind'=>'payroll']))->assertOk()->assertViewHas('items',fn($items)=>$items->total()===0);
        $this->getJson(route('tasks.index',['tab'=>'history']))->assertUnprocessable();
        $this->get(route('dashboard.employee'))->assertOk()->assertSee('data-pending-tasks="0"',false)
            ->assertSee(route('tasks.index'),false)->assertDontSee('nav-task-count',false);
        $returned->update(['status'=>'submitted']); $reopened->update(['status'=>'pending']);
        $this->get(route('dashboard.employee'))->assertOk()->assertSee('data-pending-tasks="0"',false);
    }

    public function test_executive_cannot_count_own_payroll_or_personal_timesheet_tasks(): void
    {
        $s=$this->person(); $hr=$this->role('hr_admin');
        $entry=$this->payroll($s,$hr); $this->move($hr,$entry,'submit');
        $this->week($s,'returned'); $this->leave($s,'reviewed');
        $s['user']->update(['role'=>'executive']);
        $this->assertSame(0,$this->total($s['user']));
        $this->actingAs($s['user'])->get(route('approvals.index',['tab'=>'pending']))->assertOk()->assertViewHas('items',fn($items)=>$items->total()===0);
        $this->get(route('approvals.index'))->assertOk()->assertViewHas('items',fn($items)=>$items->total()===2);
        // A creator promoted to Executive must not receive their own submission either.
        $hr->update(['role'=>'executive']);
        $this->assertSame(0,app(PendingTasks::class)->query($hr)->where('kind','payroll')->count());
    }

    public function test_counts_are_not_limited_by_pagination_and_never_decrypt_payroll_payloads(): void
    {
        $s=$this->person(); $hr=$this->role('hr_admin');
        for ($i=0;$i<27;$i++) $this->payroll($s,$hr,CarbonImmutable::parse('2024-01-01')->addMonths($i)->format('Y-m'));
        DB::table('payroll_entries')->update(['payload'=>'intentionally-unreadable-in-metadata-query']);
        $this->assertSame(27,$this->total($hr));
        $this->actingAs($hr)->get(route('approvals.index'))->assertOk()
            ->assertViewHas('items',fn($items)=>$items->total()===27 && $items->count()===25);
        $this->get(route('approvals.index',['page'=>2]))->assertOk()->assertViewHas('items',fn($items)=>$items->count()===2);
        $this->get(route('dashboard.hr'))->assertOk()->assertSee('data-pending-tasks="27"',false);
        $hr->update(['is_active'=>false]);
        $this->assertSame(0,$this->total($hr));
        $this->get(route('approvals.index'))->assertForbidden();
    }

    public function test_role_dashboards_and_task_inbox_render_matching_badges(): void
    {
        $s=$this->person(); $hr=$this->role('hr_admin'); $exec=$this->role('executive');
        $this->leave($s,'pending'); $this->week($s,'returned');
        $draft=$this->payroll($s,$hr); $submitted=$this->payroll($s,$hr,'2026-12'); $this->move($hr,$submitted,'submit');
        foreach ([$hr,$exec,$s['lead'],$s['user']] as $user) {
            $total=$this->total($user);
            $dashboard=$this->actingAs($user)->get(route($user->dashboardRoute()))->assertOk()
                ->assertSee('data-pending-tasks="'.$total.'"',false)
;
            if ($total) $dashboard->assertSee('aria-label="'.$total.' pending tasks"',false);
            else $dashboard->assertDontSee('nav-task-count',false);
            $this->preview('tasks-dashboard-'.$user->role,$dashboard->getContent());
            $route=$user->role==='employee' ? 'tasks.index' : 'approvals.index';
            $page=$this->get(route($route,['tab'=>'pending']))->assertOk()->assertViewHas('items',fn($items)=>$items->total()===$total);
            $this->preview('tasks-inbox-'.$user->role,$page->getContent());
            $attendanceTab=$this->get(route($route,['tab'=>'attendance']))->assertOk()
                ->assertSee('Attendance Request')
                ->assertSee('No attendance requests in this view.')
                ->assertSee('aria-label="Task sections"',false);
            $this->preview('tasks-attendance-'.$user->role,$attendanceTab->getContent());
            if ($user->role==='employee') $this->getJson(route($route,['tab'=>'history']))->assertUnprocessable();
            else $this->get(route($route,['tab'=>'history']))->assertOk();
        }
    }

    private function preview(string $name, string $html): void
    {
        if (!$dir=getenv('PAYROLL_PREVIEW_DIR')) return;
        if (!is_dir($dir)) mkdir($dir,0700,true);
        $html=preg_replace_callback('~<link rel="stylesheet" href="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?">~',fn($m)=>'<style>'.file_get_contents(public_path('assets/'.$m[1])).'</style>',$html);
        $html=preg_replace_callback('~<script defer src="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?"></script>~',fn($m)=>'<script>'.file_get_contents(public_path('assets/'.$m[1])).'</script>',$html);
        $html=preg_replace_callback('~src="[^"]*/assets/([^"]+\.png)"~',fn($m)=>'src="data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/'.$m[1]))).'"',$html);
        file_put_contents($dir.'/'.$name.'.html',$html);
    }
}
