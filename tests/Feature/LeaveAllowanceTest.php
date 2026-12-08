<?php
namespace Tests\Feature;

use App\Domain\Workflows\{AnnualLeave, AllowanceManager};
use App\Models\{LeaveAllowance, LeaveRequest, RosterDayMark};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class LeaveAllowanceTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;
    protected function setUp(): void { parent::setUp(); $this->travelTo(CarbonImmutable::parse('2026-11-09 12:00','Asia/Jakarta')); }
    protected function tearDown(): void { $this->travelBack(); parent::tearDown(); }
    private function funded(array $s, int $opening = 0): LeaveAllowance
    {
        $s['employee']->update(['employment_started_on'=>'2025-01-01']);
        return LeaveAllowance::query()->create(['employee_id'=>$s['employee']->id,'period_from'=>'2026-01-01','period_to'=>'2026-12-31',
            'entitlement'=>12,'carryover'=>0,'opening_used'=>$opening,'updated_by'=>$this->role('hr_admin')->id]);
    }
    private function annual(array $s, array $extra = []): array { return $this->leavePayload($s,['type'=>'annual',...$extra]); }
    private function setupPayload(array $s, array $extra = []): array
    {
        return ['employee_id'=>$s['employee']->id,'period_from'=>'2026-01-01','period_to'=>'2026-12-31','entitlement'=>12,
            'carryover'=>0,'opening_used'=>0,'reason'=>'Reconciled against HR ledger','version'=>0,...$extra];
    }
    public function test_working_days_reserve_then_consume_and_cancellation_restores_balance_and_roster(): void
    {
        $s = $this->person(); $allowance = $this->funded($s,2);
        $first = $this->shift($s,'2026-11-16'); $second = $this->shift($s,'2026-11-18');
        RosterDayMark::query()->create(['employee_id'=>$s['employee']->id,'work_date'=>'2026-11-17','mark'=>'off','updated_by'=>$s['lead']->id]);
        $data = $this->annual($s,['date_to'=>'2026-11-18']);
        $this->actingAs($s['user'])->getJson(route('leave.preview',$data))->assertOk()->assertJson(['days'=>2,'available'=>10]);
        $this->post(route('leave.store'),$data)->assertSessionHasNoErrors();
        $leave = LeaveRequest::query()->sole();
        $this->assertSame(['2026-11-16','2026-11-18'],$leave->annual_work_dates);
        $this->assertSame(['total'=>12,'used'=>2,'pending'=>2,'available'=>8,'unknown'=>0],app(AnnualLeave::class)->usage($allowance));
        $this->leaveAction($s['lead'],$leave,'review')->assertSessionHasNoErrors();
        $this->leaveAction($this->role('executive'),$leave,'approve')->assertSessionHasNoErrors();
        $this->assertSame(['total'=>12,'used'=>4,'pending'=>0,'available'=>8,'unknown'=>0],app(AnnualLeave::class)->usage($allowance));
        $this->assertSame('cancelled',$first->fresh()->status);
        $this->leaveAction($this->role('hr_admin'),$leave,'cancel',['note'=>'Employee cancelled before leave begins'])->assertSessionHasNoErrors();
        $this->assertSame(10,app(AnnualLeave::class)->usage($allowance)['available']);
        $this->assertSame('scheduled',$second->fresh()->status);
    }
    public function test_eligibility_roster_gaps_and_cross_period_requests_are_rejected(): void
    {
        $s = $this->person(); $this->shift($s,'2026-11-16'); $data = $this->annual($s,['date_to'=>'2026-11-16']);
        $this->actingAs($s['user'])->post(route('leave.store'),$data)->assertSessionHasErrors('workflow');
        $s['employee']->update(['employment_started_on'=>'2026-11-16']);
        $this->assertSame(12, app(AnnualLeave::class)->allowance($s['employee']->fresh(),'2026-11-16')->entitlement);
        $this->assertNull(app(AnnualLeave::class)->allowance($s['employee']->fresh(),'2026-11-15'));
        $this->post(route('leave.store'),$this->annual($s))->assertSessionHasErrors('workflow'); // Nov 17 not rostered.
        $this->post(route('leave.store'),$this->annual($s,['date_from'=>'2026-12-31','date_to'=>'2027-01-01']))->assertSessionHasErrors('workflow');
        $this->assertDatabaseCount('leave_requests',0);
        $this->post(route('leave.store'),$data)->assertSessionHasNoErrors(); // Employment start date is eligible without an explicit allowance.
        $this->assertSame(11,app(AnnualLeave::class)->usage(app(AnnualLeave::class)->allowance($s['employee']->fresh(),'2026-11-16'))['available']);
        $this->assertDatabaseCount('leave_allowances',0);
    }
    public function test_pending_requests_prevent_overspending_and_rejection_releases_reserved_days(): void
    {
        $s = $this->person(); $allowance = $this->funded($s,11);
        $this->shift($s,'2026-11-16'); $this->shift($s,'2026-11-17');
        $this->actingAs($s['user'])->post(route('leave.store'),$this->annual($s,['date_to'=>'2026-11-16']))->assertSessionHasNoErrors();
        $first = LeaveRequest::query()->sole();
        $this->post(route('leave.store'),$this->annual($s,['date_from'=>'2026-11-17']))->assertSessionHasErrors('workflow');
        $this->leaveAction($s['lead'],$first,'reject',['note'=>'Requested wrong date'])->assertSessionHasNoErrors();
        $this->actingAs($s['user'])->post(route('leave.store'),$this->annual($s,['date_from'=>'2026-11-17']))->assertSessionHasNoErrors();
        $this->assertSame(0,app(AnnualLeave::class)->usage($allowance)['available']);
    }
    public function test_approval_rechecks_changed_roster_without_consuming_allowance(): void
    {
        $s = $this->person(); $allowance = $this->funded($s); $this->shift($s,'2026-11-16');
        $mark = RosterDayMark::query()->create(['employee_id'=>$s['employee']->id,'work_date'=>'2026-11-17','mark'=>'off','updated_by'=>$s['lead']->id]);
        $this->actingAs($s['user'])->post(route('leave.store'),$this->annual($s))->assertSessionHasNoErrors();
        $leave = LeaveRequest::query()->sole(); $this->leaveAction($s['lead'],$leave,'review')->assertSessionHasNoErrors();
        $mark->delete(); $new = $this->shift($s,'2026-11-17');
        $this->leaveAction($this->role('executive'),$leave,'approve')->assertSessionHasErrors('workflow');
        $this->assertSame('reviewed',$leave->fresh()->status); $this->assertSame('scheduled',$new->fresh()->status);
        $this->assertSame(0,app(AnnualLeave::class)->usage($allowance)['used']);
    }
    public function test_balance_setup_is_hr_only_audited_versioned_and_cannot_reduce_reserved_usage(): void
    {
        $s = $this->person(); $data = $this->setupPayload($s);
        foreach ([$s['user'],$s['lead'],$this->role('executive')] as $actor) $this->actingAs($actor)->post(route('leave.allowance'),$data)->assertForbidden();
        $hr = $this->role('hr_admin'); $this->actingAs($hr);
        $this->post(route('leave.allowance'),[...$data,'entitlement'=>11])->assertSessionHasErrors('entitlement');
        $this->post(route('leave.allowance'),[...$data,'period_to'=>'2026-11-30'])->assertSessionHasErrors('workflow');
        $this->post(route('leave.allowance'),$data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('master_audit_logs',['entity'=>'leave_allowances','action'=>'balance_set']);
        $this->post(route('leave.allowance'),$data)->assertSessionHasErrors('workflow');
        $this->post(route('leave.allowance'),[...$data,'period_from'=>'2026-06-01','period_to'=>'2027-05-31'])->assertSessionHasErrors('workflow');
        $s['employee']->update(['employment_started_on'=>'2025-01-01']); $this->shift($s,'2026-11-16');
        $this->post(route('leave.store'),$this->annual($s,['date_to'=>'2026-11-16']))->assertSessionHasNoErrors();
        $this->post(route('leave.allowance'),[...$data,'version'=>1,'opening_used'=>12])->assertSessionHasErrors('workflow');
        $this->assertSame(0,LeaveAllowance::query()->sole()->opening_used);
    }
    public function test_balance_visibility_and_preview_authorization_follow_employee_and_team_scope(): void
    {
        $s = $this->person(); $other = $this->person(2); $this->funded($s); $this->funded($other);
        $this->actingAs($s['user'])->get(route('leave.index'))->assertOk()->assertSeeText($s['employee']->full_name)->assertDontSeeText($other['employee']->full_name);
        $this->actingAs($s['lead'])->get(route('leave.index'))->assertOk()->assertSeeText($s['employee']->full_name)->assertDontSeeText($other['employee']->full_name);
        $this->actingAs($s['user'])->getJson(route('leave.preview',$this->annual($other)))->assertForbidden();
        $this->actingAs($this->role('executive'))->get(route('leave.index'))->assertOk()->assertSeeText($other['employee']->full_name)->assertDontSeeText('Set allowance');
    }
    public function test_legacy_approved_leave_is_counted_once_per_work_date_and_unknown_usage_requires_reconciliation(): void
    {
        $s = $this->person(); $allowance = $this->funded($s);
        $first = $this->shift($s,'2026-11-10');
        $legacy = LeaveRequest::query()->create(['employee_id'=>$s['employee']->id,'team_id'=>$s['team']->id,'type'=>'annual',
            'date_from'=>'2026-11-10','date_to'=>'2026-11-10','reason'=>'Earlier deployment request','requested_by'=>$s['user']->id,'status'=>'approved',
            'schedule_backup'=>[['id'=>$first->id],['id'=>$first->id]]]);
        $this->assertSame(1,app(AnnualLeave::class)->usage($allowance)['used']);
        $legacy->update(['schedule_backup'=>[]]); $this->shift($s,'2026-11-16');
        $this->actingAs($s['user'])->post(route('leave.store'),$this->annual($s,['date_to'=>'2026-11-16']))->assertSessionHasErrors('workflow');
        $this->actingAs($this->role('hr_admin'))->post(route('leave.allowance'),$this->setupPayload($s,['version'=>1,'opening_used'=>1,'legacy_reviewed'=>1]))->assertSessionHasNoErrors();
        $this->actingAs($s['user'])->post(route('leave.store'),$this->annual($s,['date_to'=>'2026-11-16']))->assertSessionHasNoErrors();
        $this->assertSame(10,app(AnnualLeave::class)->usage($allowance->fresh())['available']);
    }
    public function test_special_leave_has_event_verification_and_does_not_consume_annual_balance(): void
    {
        $s = $this->person(); $allowance = $this->funded($s);
        foreach (['2026-11-16','2026-11-17','2026-11-18'] as $date) $this->shift($s,$date);
        $data = $this->leavePayload($s,['type'=>'marriage','date_to'=>'2026-11-18']);
        $this->actingAs($s['user'])->post(route('leave.store'),$data)->assertSessionHasErrors('workflow');
        $this->post(route('leave.store'),[...$data,'event_date'=>'2026-11-16'])->assertSessionHasNoErrors();
        $leave = LeaveRequest::query()->sole();
        $this->leaveAction($s['lead'],$leave,'review')->assertSessionHasErrors('workflow');
        $this->leaveAction($s['lead'],$leave,'review',['basis_verified'=>1])->assertSessionHasNoErrors();
        $this->leaveAction($this->role('executive'),$leave,'approve')->assertSessionHasNoErrors();
        $this->assertSame(12,app(AnnualLeave::class)->usage($allowance)['available']);
        $this->assertNull($leave->annual_work_dates);
    }
    public function test_maternity_grants_three_calendar_months_and_extension_needs_hr_medical_confirmation(): void
    {
        $s=$this->person();
        $data=$this->leavePayload($s,['type'=>'maternity','event_date'=>'2026-12-01','date_from'=>'2026-11-16','date_to'=>'2026-12-15']);
        $this->actingAs($s['user'])->post(route('leave.store'),$data)->assertSessionHasNoErrors();
        $grant=\App\Models\LeaveCaseAllowance::query()->sole();
        $this->assertSame('2027-02-15',$grant->period_to->toDateString());
        $this->assertSame(92,$grant->entitlement);
        $this->post(route('leave.store'),[...$data,'date_from'=>'2026-12-16','date_to'=>'2027-05-15','supporting_reference'=>'Doctor reference'])->assertSessionHasErrors('workflow');
        $allowance=['employee_id'=>$s['employee']->id,'type'=>'maternity','event_date'=>'2026-12-01','version'=>1,
            'period_from'=>'2026-11-16','period_to'=>'2027-05-15','entitlement'=>181,'opening_used'=>0,'reason'=>'Doctor-approved special condition'];
        $this->actingAs($this->role('hr_admin'))->post(route('leave.allowance'),$allowance)->assertSessionHasErrors('workflow');
        $this->post(route('leave.allowance'),[...$allowance,'supporting_reference'=>'HR medical reference 123'])->assertSessionHasNoErrors();
        $this->actingAs($s['user'])->post(route('leave.store'),[...$data,'date_from'=>'2026-12-16','date_to'=>'2027-05-15'])->assertSessionHasNoErrors();
    }
    public function test_employment_date_cannot_invalidate_existing_annual_leave(): void
    {
        $s = $this->person(); $this->funded($s); $this->shift($s,'2026-11-16');
        $this->actingAs($s['user'])->post(route('leave.store'),$this->annual($s,['date_to'=>'2026-11-16']))->assertSessionHasNoErrors();
        $this->expectException(ValidationException::class);
        AllowanceManager::guardEmploymentDate($s['employee']->fresh(),'2026-11-17');
    }
    public function test_modal_reopens_after_validation_failure_and_navbar_has_one_product_label(): void
    {
        $s = $this->person(); $this->funded($s);
        $this->actingAs($s['user'])->from(route('leave.index'))->post(route('leave.store'),
            $this->annual($s,['_form'=>'request','reason'=>'x']))->assertRedirect(route('leave.index'));
        // Follow the redirect before session assertions: JSON session bags must be restored by the next request.
        $response = $this->get(route('leave.index'))->assertOk()
            ->assertSee('id="leave-request" class="wf-dialog"',false)->assertSee('data-reopen="true"',false)
            ->assertSee('class="topbar-product">HRM</strong>',false)->assertDontSee('class="brand-product"',false)
            ->assertSeeText('Annual leave balance')->assertSeeText('Pending');
        $response->assertSeeText('The reason field must be at least 3 characters.');
        $this->assertStringNotContainsString('<summary>Request leave</summary>',$response->getContent());
    }
    public function test_scheduled_weekend_is_charged_and_off_only_request_is_rejected(): void
    {
        $s = $this->person(); $allowance = $this->funded($s); $this->shift($s,'2026-11-14'); // Saturday.
        RosterDayMark::query()->create(['employee_id'=>$s['employee']->id,'work_date'=>'2026-11-15','mark'=>'off','updated_by'=>$s['lead']->id]);
        $this->actingAs($s['user'])->post(route('leave.store'),$this->annual($s,['date_from'=>'2026-11-15','date_to'=>'2026-11-15']))->assertSessionHasErrors('workflow');
        $this->post(route('leave.store'),$this->annual($s,['date_from'=>'2026-11-14','date_to'=>'2026-11-15']))->assertSessionHasNoErrors();
        $this->assertSame(1,app(AnnualLeave::class)->usage($allowance)['pending']);
    }

}
