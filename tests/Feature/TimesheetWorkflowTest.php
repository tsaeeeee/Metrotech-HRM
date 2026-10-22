<?php
namespace Tests\Feature;
use App\Domain\Workflows\WeekSummary;
use App\Models\{AttendancePunch, WeeklyTimesheet, WorkflowEvent};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class TimesheetWorkflowTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;
    protected function setUp(): void { parent::setUp(); $this->travelTo(CarbonImmutable::parse('2026-11-09 12:00', 'Asia/Jakarta')); }
    protected function tearDown(): void { $this->travelBack(); parent::tearDown(); }

    public function test_week_review_owner_approval_and_reopen_are_audited_and_role_scoped(): void
    {
        $s = $this->person(); $this->attendance($this->shift($s)); $owner = $this->role('executive');
        $this->actingAs($s['user'])->post($this->weekUrl($s), $this->reviewPayload($s,'submit'))->assertForbidden();
        $this->actingAs($s['lead'])->post($this->weekUrl($s), $this->reviewPayload($s,'submit'))->assertRedirect()->assertSessionHasNoErrors();
        $sheet = WeeklyTimesheet::query()->sole(); $this->assertSame('pending',$sheet->status);
        $this->get(route('timesheets.show',[$s['employee'],$s['team'],'week'=>'2026-11-02']))->assertOk()->assertSeeText('8.0h');
        $this->actingAs($s['lead'])->post($this->weekUrl($s),$this->reviewPayload($s,'approve'))->assertForbidden();
        $this->actingAs($owner)->get(route('timesheets.index'))->assertOk()->assertSeeText('Needs attention');
        $approve = $this->reviewPayload($s,'approve');
        $this->post($this->weekUrl($s),$approve)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('approved',$sheet->fresh()->status);
        $this->post($this->weekUrl($s),$approve)->assertSessionHasErrors('workflow');
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'reopen'))->assertSessionHasErrors('workflow');
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'reopen', extra:['note'=>'New evidence received']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('reopened',$sheet->fresh()->status);
        $this->assertSame(['submit','approve','reopen'],WorkflowEvent::query()->pluck('action')->all());
        $this->assertDatabaseCount('attendance_punches',2);
    }
    public function test_only_returned_dates_can_be_corrected_and_original_punches_are_immutable(): void
    {
        $s = $this->person(); $session = $this->attendance($this->shift($s), 180); $original = AttendancePunch::query()->get()->map->getAttributes()->all();
        $this->actingAs($s['lead'])->post($this->weekUrl($s),$this->reviewPayload($s,'submit'))->assertSessionHasErrors('workflow');
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'return',extra:['dates'=>['2026-11-02'],'note'=>'Explain early checkout']))->assertRedirect()->assertSessionHasNoErrors();
        $sheet = WeeklyTimesheet::query()->sole();
        $this->actingAs($s['user'])->get(route('timesheets.show',[$s['employee'],$s['team'],'week'=>'2026-11-02']))->assertOk()->assertSeeText('Returned dates');
        $correction = ['version'=>$sheet->version,'work_date'=>'2026-11-03','reason'=>'Forgot clock out'];
        $this->actingAs($s['user'])->post(route('timesheets.correct',$sheet),$correction)->assertSessionHasErrors('workflow');
        $this->post(route('timesheets.correct',$sheet),[...$correction,'work_date'=>'2026-11-02','proposed_in'=>'2026-11-02T08:00','proposed_out'=>'2026-11-02T16:00'])->assertRedirect()->assertSessionHasNoErrors();
        $stale = $this->reviewPayload($s,'submit',extra:['note'=>'Verified with supervisor']);
        $this->post(route('timesheets.correct',$sheet),[...$correction,'work_date'=>'2026-11-02','reason'=>'Corrected explanation'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($s['lead'])->post($this->weekUrl($s),$stale)->assertSessionHasErrors('workflow');
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'submit',extra:['note'=>'Verified explanation; accept recorded hours']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(180,$sheet->fresh()->snapshot[0]['correction']['minutes']);
        $this->assertSame(180,$session->fresh()->elapsed_minutes);
        $this->assertSame($original,AttendancePunch::query()->get()->map->getAttributes()->all());
        $this->actingAs($this->role('executive'))->post($this->weekUrl($s),$this->reviewPayload($s,'approve'))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($s['user'])->get(route('timesheets.show',[$s['employee'],$s['team'],'week'=>'2026-11-02']))->assertOk()->assertSeeText('Exception reviewed')->assertDontSee('private/test.jpg');
    }
    public function test_proposed_overnight_times_remain_separate_and_invalid_times_are_rejected(): void
    {
        $s = $this->person(); $this->shift($s,'2026-11-08','22:00','06:00');
        $this->actingAs($s['lead'])->post($this->weekUrl($s),$this->reviewPayload($s,'return',extra:['dates'=>['2026-11-08'],'note'=>'Device failed']))->assertRedirect()->assertSessionHasNoErrors();
        $sheet = WeeklyTimesheet::query()->sole();
        $data = ['version'=>$sheet->version,'work_date'=>'2026-11-08','reason'=>'Verified overnight work','proposed_in'=>'2026-11-08T22:00','proposed_out'=>'2026-11-08T06:00'];
        $this->actingAs($s['user'])->post(route('timesheets.correct',$sheet),$data)->assertSessionHasErrors('workflow');
        $this->post(route('timesheets.correct',$sheet),[...$data,'proposed_out'=>'2026-11-09T06:00'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($s['lead'])->post($this->weekUrl($s),$this->reviewPayload($s,'submit',extra:['note'=>'Verified against work log']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(480,$sheet->fresh()->snapshot[6]['correction']['minutes']);
        $this->assertSame(0,$sheet->fresh()->snapshot[6]['minutes']);
        $this->assertDatabaseCount('attendance_sessions',0);
    }
    public function test_week_stays_open_through_sunday_overnight_clockout_window(): void
    {
        $s = $this->person(); $this->attendance($this->shift($s,'2026-11-08','22:00','06:00'));
        $this->travelTo(CarbonImmutable::parse('2026-11-09 09:59','Asia/Jakarta'));
        $this->actingAs($s['lead'])->post($this->weekUrl($s),$this->reviewPayload($s,'submit'))->assertSessionHasErrors('workflow');
        $this->travelTo(CarbonImmutable::parse('2026-11-09 10:01','Asia/Jakarta'));
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'submit'))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2026-11-08',WeeklyTimesheet::query()->sole()->snapshot[6]['date']);
        $this->assertSame(480,WeeklyTimesheet::query()->sole()->snapshot[6]['minutes']);
    }
    public function test_stale_source_and_out_of_scope_team_are_rejected(): void
    {
        $s = $this->person(); $other = $this->person(2); $session = $this->attendance($this->shift($s)); $this->attendance($this->shift($other));
        $payload = $this->reviewPayload($s,'submit'); $session->update(['elapsed_minutes'=>490]);
        $this->actingAs($s['lead'])->post($this->weekUrl($s),$payload)->assertSessionHasErrors('workflow');
        $this->get(route('timesheets.show',[$other['employee'],$other['team'],'week'=>'2026-11-02']))->assertForbidden();
        $this->post($this->weekUrl($other),$this->reviewPayload($other,'submit'))->assertForbidden();
        $this->get(route('timesheets.show',[$other['employee'],$s['team'],'week'=>'2026-11-02']))->assertForbidden();
        $this->get(route('timesheets.index',['week'=>'2026-11-02']))->assertOk()->assertSeeText($s['employee']->full_name)->assertDontSeeText($other['employee']->full_name);
    }
    public function test_self_review_is_denied_and_transfer_preserves_historical_team_scope(): void
    {
        $s = $this->person(); $other = $this->person(2); $this->attendance($this->shift($s));
        $s['user']->update(['role'=>'team_lead']); $s['user']->leadTeams()->attach($s['team']);
        $this->actingAs($s['user'])->post($this->weekUrl($s),$this->reviewPayload($s,'submit'))->assertForbidden();
        $s['employee']->currentMembership()->update(['ended_at'=>now()]);
        $s['employee']->memberships()->create(['team_id'=>$other['team']->id,'started_at'=>now()]);
        $this->actingAs($s['lead'])->get(route('timesheets.show',[$s['employee'],$s['team'],'week'=>'2026-11-02']))->assertOk()->assertSeeText('8.0h');
        $this->actingAs($other['lead'])->get(route('timesheets.show',[$s['employee'],$s['team'],'week'=>'2026-11-02']))->assertForbidden();
        $newTeamSummary = app(WeekSummary::class)->build($s['employee']->id,$other['team']->id,'2026-11-02');
        $this->assertSame(0,collect($newTeamSummary['rows'])->sum('minutes'));
    }
    public function test_return_requires_selected_dates_and_every_date_needs_a_correction(): void
    {
        $s = $this->person(); $this->shift($s); $this->shift($s,'2026-11-03');
        $this->actingAs($s['lead'])->post($this->weekUrl($s),$this->reviewPayload($s,'return',extra:['dates'=>['2026-11-10'],'note'=>'Wrong week']))->assertSessionHasErrors('workflow');
        $this->post($this->weekUrl($s),$this->reviewPayload($s,'return',extra:['dates'=>['2026-11-02','2026-11-03'],'note'=>'Explain absence']))->assertRedirect()->assertSessionHasNoErrors();
        $sheet = WeeklyTimesheet::query()->sole();
        $this->actingAs($s['user'])->post(route('timesheets.correct',$sheet),['version'=>1,'work_date'=>'2026-11-02','reason'=>'Absent with permission'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($s['lead'])->post($this->weekUrl($s),$this->reviewPayload($s,'submit',extra:['note'=>'Reviewed']))->assertSessionHasErrors('workflow');
        $this->assertSame('returned',$sheet->fresh()->status);
    }
}
