<?php
namespace Tests\Feature;

use App\Domain\Workflows\PendingTasks;
use App\Models\{AttendanceCase,AttendancePunch,AttendanceSession,LeaveRequest,WeeklyTimesheet};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,Storage};
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class SimplifiedFlowTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;
    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-09 12:00','Asia/Jakarta'));
        config(['workflow_mail.enabled'=>false]);
    }
    protected function tearDown(): void { $this->travelBack(); parent::tearDown(); }
    private function correction(array $s): array {
        return ['_form'=>'attendance-request','employee_id'=>$s['employee']->id,'kind'=>'correction','work_date'=>'2026-11-02',
            'claimed_in'=>'2026-11-02T08:00','claimed_out'=>'2026-11-02T17:00','unpaid_break_minutes'=>60,'reason'=>'Work log confirms the actual checkout.'];
    }
    public function test_weekly_routes_tasks_locks_and_mail_are_retired_without_deleting_history(): void {
        $s=$this->person();
        WeeklyTimesheet::create(['employee_id'=>$s['employee']->id,'team_id'=>$s['team']->id,'week_start'=>'2026-11-02',
            'status'=>'approved','snapshot'=>[],'source_hash'=>str_repeat('a',64),'version'=>1]);
        $this->actingAs($s['user'])->get('/timesheets')->assertNotFound();
        $this->post('/timesheets/'.$s['employee']->id.'/'.$s['team']->id)->assertNotFound();
        $this->post('/timesheet-corrections/1')->assertNotFound();
        $this->get(route('dashboard.employee'))->assertOk()->assertDontSeeText('Timesheets');
        $this->post(route('leave.store'),$this->leavePayload($s,['type'=>'sick','date_from'=>'2026-11-03','date_to'=>'2026-11-03']))->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('timesheet',app(PendingTasks::class)->summary($s['user'])['counts']);
        config(['workflow_mail.enabled'=>true]);
        $this->assertFalse(app(\App\Domain\Notifications\WorkflowMail::class)->allowed($s['user'],'timesheet',1,'return','employee'));
        $this->assertDatabaseCount('weekly_timesheets',1);
    }
    public function test_correction_two_stage_approval_preserves_raw_punches_in_both_policy_modes(): void {
        Storage::fake('local');
        foreach ([false,true] as $i=>$policy) {
            config(['company_policy.enabled'=>$policy]);
            $s=$this->person($i+1); $other=$this->person($i+10);
            $final=$this->role('executive'); $s['team']->update(['group_leader_id'=>$final->id]);
            $session=$this->attendance($this->shift($s),420);
            $raw=AttendancePunch::where('attendance_session_id',$session->id)->get()->map->getAttributes()->all();
            $this->actingAs($s['user'])->post(route('attendance.cases.store'),[...$this->correction($s),'document'=>UploadedFile::fake()->image('work-log.png')])->assertSessionHasNoErrors();
            $case=AttendanceCase::where('employee_id',$s['employee']->id)->sole();
            $this->assertSame(1,app(PendingTasks::class)->summary($s['lead'])['counts']['attendance']);
            $this->actingAs($final)->get(route('attendance.cases.document',$case))->assertOk();
            $this->actingAs($other['user'])->get(route('attendance.cases.document',$case))->assertForbidden();
            $this->actingAs($final)->post(route('attendance.cases.decide',$case),['action'=>'approve'])->assertForbidden();
            $this->actingAs($other['lead'])->post(route('attendance.cases.decide',$case),['action'=>'review'])->assertForbidden();
            $this->actingAs($s['user'])->post(route('attendance.cases.decide',$case),['action'=>'review'])->assertForbidden();
            $this->actingAs($s['lead'])->post(route('attendance.cases.decide',$case),['action'=>'review'])->assertSessionHasNoErrors();
            $this->assertSame('insufficient_hours',$session->fresh()->status);
            $this->assertSame(1,app(PendingTasks::class)->summary($final)['counts']['attendance']);
            $this->actingAs($final)->post(route('attendance.cases.decide',$case),['action'=>'approve'])->assertSessionHasNoErrors();
            $this->assertSame('approved',$case->fresh()->status);
            $this->assertSame('corrected',$session->fresh()->status);
            $this->assertEquals(480,$session->fresh()->effective_minutes);
            $this->assertSame(420,$session->fresh()->elapsed_minutes);
            $this->assertSame($raw,AttendancePunch::where('attendance_session_id',$session->id)->get()->map->getAttributes()->all());
            $this->post(route('attendance.cases.decide',$case),['action'=>'approve'])->assertForbidden();
            $this->get(route('approvals.index',['tab'=>'history','kind'=>'attendance']))->assertOk()->assertSeeText($s['employee']->full_name);
        }
    }
    public function test_stale_correction_and_invalid_times_are_rejected(): void {
        $s=$this->person(); $session=$this->attendance($this->shift($s));
        $data=$this->correction($s);
        $this->actingAs($s['user'])->post(route('attendance.cases.store'),[...$data,'claimed_out'=>'2026-11-02T07:00'])->assertSessionHasErrors('workflow');
        $this->post(route('attendance.cases.store'),[...$data,'unpaid_break_minutes'=>1000])->assertSessionHasErrors('workflow');
        $this->post(route('attendance.cases.store'),$data)->assertSessionHasNoErrors();
        $case=AttendanceCase::sole();
        $this->post(route('attendance.cases.store'),$data)->assertSessionHasErrors('workflow');
        $this->actingAs($s['lead'])->post(route('attendance.cases.decide',$case),['action'=>'review'])->assertSessionHasNoErrors();
        $session->update(['effective_minutes'=>440]);
        $this->actingAs($this->role('executive'))->post(route('attendance.cases.decide',$case),['action'=>'approve'])->assertSessionHasErrors('workflow');
        $this->assertSame('reviewed',$case->fresh()->status);
        $this->assertEquals(440,$session->fresh()->effective_minutes);
    }
    public function test_short_hours_explanation_does_not_invent_worked_hours_and_rejection_needs_reason(): void {
        $s=$this->person(); $session=$this->attendance($this->shift($s),180);
        $this->actingAs($s['user'])->post(route('attendance.cases.store'),[...$this->correction($s),'kind'=>'hours'])->assertSessionHasNoErrors();
        $case=AttendanceCase::sole();
        $this->actingAs($s['lead'])->post(route('attendance.cases.decide',$case),['action'=>'reject'])->assertSessionHasErrors('note');
        $this->post(route('attendance.cases.decide',$case),['action'=>'review'])->assertSessionHasNoErrors();
        $this->actingAs($this->role('executive'))->post(route('attendance.cases.decide',$case),['action'=>'approve'])->assertSessionHasNoErrors();
        $this->assertSame(180,$session->fresh()->elapsed_minutes);
        $this->assertNull($session->fresh()->effective_minutes);
        $this->assertSame('insufficient_hours',$session->fresh()->status);
    }
    public function test_inactive_or_unassigned_reviewer_cannot_decide_or_download(): void {
        config(['company_policy.enabled'=>true]);
        $s=$this->person(); $final=$this->role('employee'); $s['team']->update(['group_leader_id'=>$final->id]);
        $this->attendance($this->shift($s));
        $this->actingAs($s['user'])->post(route('attendance.cases.store'),$this->correction($s))->assertSessionHasNoErrors();
        $case=AttendanceCase::sole();
        $this->actingAs($s['lead'])->post(route('attendance.cases.decide',$case),['action'=>'review'])->assertSessionHasNoErrors();
        $s['team']->update(['group_leader_id'=>$s['lead']->id]);
        $this->post(route('attendance.cases.decide',$case),['action'=>'approve'])->assertForbidden();
        $this->actingAs($final)->post(route('attendance.cases.decide',$case),['action'=>'approve'])->assertForbidden();
        $this->get(route('attendance.cases.document',$case))->assertForbidden();
    }
    public function test_sick_leave_upload_is_private_validated_and_cleaned_up_on_failure(): void {
        Storage::fake('local'); $s=$this->person(); $other=$this->person(2);
        foreach ([false,true] as $i=>$policy) {
            config(['company_policy.enabled'=>$policy]);
            $data=$this->leavePayload($s,['type'=>'sick','date_from'=>'2026-11-'.(16+$i),'date_to'=>'2026-11-'.(16+$i),'document'=>UploadedFile::fake()->image('medical.png')]);
            $this->actingAs($s['user'])->post(route('leave.store'),$data)->assertSessionHasNoErrors();
            $leave=LeaveRequest::latest('id')->first();
            Storage::disk('local')->assertExists($leave->document_path);
            $this->get(route('leave.document',$leave))->assertOk()->assertHeader('Cache-Control','no-store, private');
            $this->actingAs($other['user'])->get(route('leave.document',$leave))->assertForbidden();
            $count=count(Storage::disk('local')->allFiles());
            $this->actingAs($s['user'])->post(route('leave.store'),[...$data,'document'=>UploadedFile::fake()->image('duplicate.png')])->assertSessionHasErrors('workflow');
            $this->assertCount($count,Storage::disk('local')->allFiles());
        }
        $this->post(route('leave.store'),[...$this->leavePayload($s),'document'=>UploadedFile::fake()->create('script.html',5,'text/html')])->assertSessionHasErrors('document');
        $this->post(route('leave.store'),[...$this->leavePayload($s),'document'=>UploadedFile::fake()->image('big.png')->size(5121)])->assertSessionHasErrors('document');
    }
    public function test_forms_render_without_weekly_controls_for_browser_interaction_checks(): void {
        $s=$this->person(); $this->shift($s); $this->role('executive');
        foreach ([$s['user'],$this->role('hr_admin')] as $actor) {
            $this->actingAs($actor);
            foreach (['leave.index'=>'leave','attendance.cases'=>'attendance'] as $route=>$name) {
                $page=$this->get(route($route))->assertOk()->assertDontSeeText('Timesheets');
                if (!$dir=getenv('PAYROLL_PREVIEW_DIR')) continue;
                if (!is_dir($dir)) mkdir($dir,0700,true);
                $html=preg_replace_callback('~<link rel="stylesheet" href="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?">~',fn($m)=>'<style>'.file_get_contents(public_path('assets/'.$m[1])).'</style>',$page->getContent());
                $html=preg_replace_callback('~<script defer src="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?"></script>~',fn($m)=>'<script>'.file_get_contents(public_path('assets/'.$m[1])).'</script>',$html);
                $html=preg_replace('~https?://[^\" ]+/assets/metrotech-logo.png~','data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/metrotech-logo.png'))),$html);
                file_put_contents($dir.'/flow-'.$name.'-'.$actor->role.'.html',$html);
            }
        }
    }
}
