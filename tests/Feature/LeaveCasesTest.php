<?php
namespace Tests\Feature;
use App\Domain\Workflows\CaseLeave;
use App\Models\{LeaveCaseAllowance, LeaveRequest, RosterDayMark};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class LeaveCasesTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;
    protected function setUp(): void { parent::setUp(); $this->travelTo(CarbonImmutable::parse('2026-11-09 12:00','Asia/Jakarta')); }
    protected function tearDown(): void { $this->travelBack(); parent::tearDown(); }
    private function marriage(array $s, array $extra=[]): array { return $this->leavePayload($s,['type'=>'marriage','event_date'=>'2026-11-16',...$extra]); }
    public function test_split_marriage_requests_share_three_day_limit_and_withdrawal_releases_reservation(): void
    {
        $s=$this->person(); foreach (range(16,19) as $d) $this->shift($s,'2026-11-'.$d);
        $this->actingAs($s['user'])->post(route('leave.store'),$this->marriage($s))->assertSessionHasNoErrors();
        $first=LeaveRequest::query()->sole();
        $this->getJson(route('leave.preview',$this->marriage($s,['date_from'=>'2026-11-18','date_to'=>'2026-11-18'])))->assertOk()->assertJson(['days'=>1,'available'=>1,'unit'=>'working']);
        $this->post(route('leave.store'),$this->marriage($s,['date_from'=>'2026-11-18','date_to'=>'2026-11-18']))->assertSessionHasNoErrors();
        $this->post(route('leave.store'),$this->marriage($s,['date_from'=>'2026-11-19','date_to'=>'2026-11-19']))->assertSessionHasErrors('workflow');
        $this->leaveAction($s['user'],$first,'cancel',['note'=>'Use fewer days'])->assertSessionHasNoErrors();
        $this->getJson(route('leave.preview',$this->marriage($s,['date_from'=>'2026-11-19','date_to'=>'2026-11-19'])))->assertOk()->assertJson(['available'=>2]);
        $this->assertDatabaseCount('leave_case_allowances',1);
        $this->get(route('leave.index',['balance_type'=>'marriage']))->assertOk()->assertSeeText('NIK WF1');
    }
    public function test_off_dates_are_not_charged_and_approval_consumes_once(): void
    {
        $s=$this->person(); $this->shift($s,'2026-11-16');
        RosterDayMark::query()->create(['employee_id'=>$s['employee']->id,'work_date'=>'2026-11-17','mark'=>'off','updated_by'=>$s['lead']->id]);
        $this->actingAs($s['user'])->post(route('leave.store'),$this->marriage($s))->assertSessionHasNoErrors();
        $leave=LeaveRequest::query()->sole();
        $this->leaveAction($s['lead'],$leave,'review',['basis_verified'=>1])->assertSessionHasNoErrors();
        $this->leaveAction($this->role('executive'),$leave,'approve')->assertSessionHasNoErrors();
        $grant=LeaveCaseAllowance::query()->sole();
        $usage=app(CaseLeave::class)->usage($s['employee']->id,'marriage','2026-11-16',$grant);
        $this->assertSame(['total'=>3,'used'=>1,'pending'=>0,'available'=>2],$usage);
    }
    public function test_hr_can_set_each_type_without_reducing_statutory_or_reserved_days(): void
    {
        $s=$this->person(); $data=['employee_id'=>$s['employee']->id,'type'=>'marriage','event_date'=>'2026-11-16','entitlement'=>2,'opening_used'=>0,'version'=>0,'reason'=>'Company benefit'];
        $this->actingAs($s['user'])->post(route('leave.allowance'),$data)->assertForbidden();
        $this->actingAs($this->role('hr_admin'))->post(route('leave.allowance'),$data)->assertSessionHasErrors('workflow');
        $this->post(route('leave.allowance'),[...$data,'entitlement'=>4])->assertSessionHasNoErrors();
        $this->getJson(route('leave.allowance.lookup',['employee_id'=>$s['employee']->id,'type'=>'marriage','event_date'=>'2026-11-16']))->assertOk()->assertJsonPath('allowance.entitlement',4);
        $this->post(route('leave.allowance'),[...$data,'entitlement'=>4])->assertSessionHasErrors('workflow');
        foreach (range(16,19) as $d) $this->shift($s,'2026-11-'.$d);
        $this->actingAs($s['user'])->post(route('leave.store'),$this->marriage($s,['date_to'=>'2026-11-19']))->assertSessionHasNoErrors();
        $this->actingAs($this->role('hr_admin'))->post(route('leave.allowance'),[...$data,'version'=>1,'entitlement'=>3])->assertSessionHasErrors('workflow');
    }
    public function test_variable_leave_duration_is_confirmed_at_review_then_enforced_per_case(): void
    {
        $s=$this->person(); $data=$this->leavePayload($s,['type'=>'sick','event_date'=>'2026-11-16']);
        $this->actingAs($s['user'])->getJson(route('leave.preview',$data))->assertOk()->assertJson(['requires_confirmation'=>true,'days'=>2]);
        $this->post(route('leave.store'),$data)->assertSessionHasNoErrors();
        $grant=LeaveCaseAllowance::query()->sole(); $this->assertNull($grant->entitlement);
        $leave=LeaveRequest::query()->sole(); $this->leaveAction($s['lead'],$leave,'review')->assertSessionHasNoErrors();
        $this->assertSame(2,$grant->fresh()->entitlement);
        $this->actingAs($s['user'])->post(route('leave.store'),[...$data,'date_from'=>'2026-11-18','date_to'=>'2026-11-18'])->assertSessionHasErrors('workflow');
        $this->leaveAction($this->role('executive'),$leave,'approve')->assertSessionHasNoErrors();
    }
    public function test_menstrual_event_is_limited_to_first_two_days_and_all_legal_types_are_available(): void
    {
        $s=$this->person(); $data=$this->leavePayload($s,['type'=>'menstrual','event_date'=>'2026-11-16','date_to'=>'2026-11-18']);
        $this->actingAs($s['user'])->post(route('leave.store'),$data)->assertSessionHasErrors('workflow');
        $this->post(route('leave.store'),[...$data,'date_to'=>'2026-11-17'])->assertSessionHasNoErrors();
        $response=$this->get(route('leave.index',['request'=>1]))->assertOk()->assertSee('data-reopen="true"',false);
        foreach (array_keys(LeaveRequest::TYPES) as $type) $response->assertSee('value="'.$type.'"',false);
    }
    public function test_case_balances_and_lookup_do_not_leak_across_employee_or_team_scope(): void
    {
        $s=$this->person(); $other=$this->person(2);
        $this->actingAs($other['user'])->post(route('leave.store'),$this->leavePayload($other,['type'=>'sick']))->assertSessionHasNoErrors();
        $this->actingAs($s['user'])->get(route('leave.index',['balance_type'=>'sick']))->assertOk()->assertDontSeeText($other['employee']->full_name);
        $this->getJson(route('leave.allowance.lookup',['employee_id'=>$other['employee']->id,'type'=>'sick','event_date'=>'2026-11-16']))->assertForbidden();
        $this->actingAs($s['lead'])->get(route('leave.index',['balance_type'=>'sick']))->assertOk()->assertDontSeeText($other['employee']->full_name);
    }
}
