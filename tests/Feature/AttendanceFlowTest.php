<?php

namespace Tests\Feature;

use App\Domain\Scheduling\ShiftClock;
use App\Models\AttendanceCase;
use App\Models\AttendancePunch;
use App\Models\AttendanceSession;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\ShiftAssignment;
use App\Models\ShiftTemplate;
use App\Models\Team;
use App\Models\User;
use App\Models\Worksite;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function scenario(
        string $policy = 'ms', int $suffix = 1, string $startTime = '08:00', string $endTime = '16:00'
    ): array {
        $department = Department::query()->firstOrCreate(['code' => 'OPS'], ['name' => 'Ops']);
        $position = Position::query()->firstOrCreate(
            ['department_id' => $department->id, 'name' => 'Engineer']
        );
        $user = User::factory()->create([
            'name' => 'Engineer '.$suffix, 'email' => 'tester'.$suffix.'@example.invalid',
            'role' => 'employee', 'is_active' => true,
        ]);
        $employee = Employee::query()->create([
            'employee_number' => 'AT000'.$suffix,
            'full_name' => 'Engineer '.$suffix,
            'work_email' => $user->email, 'position_id' => $position->id,
            'is_active' => true,
        ]);
        $employee->user_id = $user->id;
        $employee->save();

        $team = Team::query()->create([
            'code' => 'T'.$suffix, 'name' => 'Team '.$suffix, 'policy_type' => $policy,
            'is_active' => true,
        ]);
        $employee->memberships()->create([
            'team_id' => $team->id,
            'started_at' => now('Asia/Jakarta')->subDays(2),
        ]);
        $template = ShiftTemplate::query()->create([
            'code' => 'SHIFT'.$suffix, 'name' => 'Day Shift',
            'start_time' => $startTime, 'end_time' => $endTime,
            'duration_minutes' => ShiftClock::minutes($startTime, $endTime), 'is_active' => true,
        ]);
        $site = Worksite::query()->create([
            'code' => 'SITE'.$suffix, 'name' => 'Test Worksite '.$suffix,
            'latitude' => -6.21462, 'longitude' => 106.84513,
            'geofence_radius_m' => 150, 'max_accuracy_m' => 80,
            'timezone' => 'Asia/Jakarta', 'is_active' => true,
        ]);

        $day = CarbonImmutable::now('Asia/Jakarta')->addDays(3)->startOfDay();
        [$start, $end] = ShiftClock::window(
            $day->format('Y-m-d'), $startTime, $endTime, 'Asia/Jakarta'
        );
        $start = CarbonImmutable::parse($start, 'UTC');
        $end = CarbonImmutable::parse($end, 'UTC');
        $shift = ShiftAssignment::query()->create([
            'employee_id' => $employee->id, 'team_id' => $team->id,
            'shift_template_id' => $template->id,
            'worksite_id' => $policy === 'ms' ? $site->id : null,
            'work_date' => $day->toDateString(),
            'timezone' => 'Asia/Jakarta', 'policy_type' => $policy,
            'starts_at_utc' => $start, 'ends_at_utc' => $end,
            'status' => 'scheduled',
        ]);
        return compact('user','employee','team','template','site','shift','start','end');
    }

    private function payload(ShiftAssignment $shift, string $type, float $lat = -6.21462,
        float $lon = 106.84513, float $accuracy = 15): array
    {
        return [
            'shift_assignment_id' => $shift->id,
            'type' => $type,
            'latitude' => $lat,
            'longitude' => $lon,
            'accuracy_m' => $accuracy,
            'position_time_ms' => CarbonImmutable::now('UTC')->getTimestampMs(),
            'selfie' => UploadedFile::fake()->image('camera.jpg', 420, 420),
        ];
    }

    public function test_shift_two_opens_at_1500_wib_for_the_list_capture_and_punch(): void
    {
        Storage::fake('local');
        config(['company_policy.enabled' => true]);
        $s = $this->scenario('ms', 1, '16:00', '00:00');
        $this->actingAs($s['user']);
        $capture = route('attendance.capture', ['shiftAssignment' => $s['shift']->id, 'type' => 'in']);
        $opens = $s['start']->timezone('Asia/Jakarta')->setTime(15, 0)->utc();

        $this->travelTo($opens->subSecond());
        $this->get(route('attendance.index'))->assertOk()->assertDontSee($capture);
        $this->get($capture)->assertForbidden();
        $this->post(route('attendance.punch'), $this->payload($s['shift'], 'in'))
            ->assertSessionHasErrors('shift');
        $this->assertDatabaseCount('attendance_sessions', 0);
        $this->assertDatabaseCount('attendance_punches', 0);

        $this->travelTo($opens);
        $this->get(route('attendance.index'))->assertOk()->assertSee($capture);
        $this->get($capture)->assertOk();
        $this->post(route('attendance.punch'), $this->payload($s['shift'], 'in'))
            ->assertRedirect(route('attendance.index'))->assertSessionHasNoErrors();
        $this->assertTrue(AttendanceSession::query()->sole()->clock_in_at_utc->equalTo($opens));
        $this->assertDatabaseCount('attendance_punches', 1);
    }

    public function test_ms_shift_two_late_unlock_starts_after_161500_wib_with_company_policy(): void
    {
        Storage::fake('local');
        config(['company_policy.enabled' => true]);
        $onTime = $this->scenario('ms', 1, '16:00', '00:00');
        $late = $this->scenario('ms', 2, '16:00', '00:00');
        $this->travelTo($onTime['start']->addMinutes(15));
        $this->actingAs($onTime['user'])->post(route('attendance.punch'), $this->payload($onTime['shift'], 'in'))
            ->assertRedirect(route('attendance.index'))->assertSessionHasNoErrors();

        $this->travelTo($late['start']->addMinutes(15)->addSecond());
        $this->actingAs($late['user'])->post(route('attendance.punch'), $this->payload($late['shift'], 'in'))
            ->assertSessionHasErrors(['shift' => 'More than 15 minutes late. Request a Clock In unlock in My Attendance.']);
        $this->assertDatabaseMissing('attendance_sessions', ['shift_assignment_id' => $late['shift']->id]);
    }

    public function test_ms_in_out_writes_private_reencoded_photo_server_time_and_valid_hours(): void
    {
        Storage::fake('local');
        $s = $this->scenario();
        $this->travelTo($s['start']);
        $this->actingAs($s['user']);
        $this->get(route('attendance.index'))->assertOk()->assertSeeText('My Attendance')
            ->assertSeeText('Clock In')->assertSee('my/attendance/capture/');
        $this->post(route('attendance.punch'), $this->payload($s['shift'],'in'))
            ->assertRedirect(route('attendance.index'));
        $session = AttendanceSession::query()->sole();
        $this->assertSame('open', $session->status);
        $this->assertSame($s['start']->format('Y-m-d H:i:s'), $session->clock_in_at_utc->format('Y-m-d H:i:s'));
        $punch = AttendancePunch::query()->sole();
        $this->assertNotNull($punch->distance_m);
        $this->assertSame(0, $punch->distance_m);
        Storage::disk('local')->assertExists($punch->evidence_private_path);
        $binary = Storage::disk('local')->get($punch->evidence_private_path);
        $this->assertSame(hash('sha256', $binary), $punch->evidence_sha256);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($binary)[2]);

        $result = $this->get(route('attendance.evidence', $punch))->assertOk()
            ->assertHeader('Content-Type','image/jpeg');
        $directives = array_map('trim', explode(',', $result->headers->get('Cache-Control')));
        $this->assertContains('private', $directives);
        $this->assertContains('no-store', $directives);
        $this->assertNotContains('public', $directives);

        $this->travelTo($s['end']);
        $this->post(route('attendance.punch'), $this->payload($s['shift'],'out'))
            ->assertRedirect();
        $this->assertDatabaseCount('attendance_punches', 2);
        $session->refresh();
        $this->assertSame('valid', $session->status);
        $this->assertSame(480, $session->elapsed_minutes);
    }

    public function test_mobile_early_checkout_is_saved_and_flagged_not_dropped(): void
    {
        Storage::fake('local');
        $s = $this->scenario('mobile');
        $this->travelTo($s['start']);
        $this->actingAs($s['user'])->post(route('attendance.punch'),
            $this->payload($s['shift'],'in',-6.9,107.6))->assertRedirect();
        $this->travelTo($s['start']->addHours(3));
        $this->post(route('attendance.punch'),
            $this->payload($s['shift'],'out',-6.87,107.62))->assertRedirect();
        $this->assertSame('insufficient_hours', AttendanceSession::query()->sole()->status);
        $this->assertSame(180, AttendanceSession::query()->sole()->elapsed_minutes);
        $this->assertDatabaseCount('attendance_punches', 2);
    }

    public function test_open_shift_can_clock_out_after_the_previous_four_hour_limit(): void
    {
        Storage::fake('local');
        $s = $this->scenario('mobile');
        $this->travelTo($s['start']);
        $this->actingAs($s['user'])->post(
            route('attendance.punch'), $this->payload($s['shift'], 'in')
        )->assertRedirect()->assertSessionHasNoErrors();

        $this->travelTo($s['end']->addHours(8));
        $this->get(route('attendance.index'))->assertOk()
            ->assertSeeText('Clock Out')
            ->assertSee(route('attendance.capture', [
                'shiftAssignment' => $s['shift']->id, 'type' => 'out',
            ]));
        $this->get(route('attendance.capture', [
            'shiftAssignment' => $s['shift']->id, 'type' => 'out',
        ]))->assertOk()->assertSeeText('Clock Out');
        $this->post(route('attendance.punch'), $this->payload($s['shift'], 'out'))
            ->assertRedirect()->assertSessionHasNoErrors();

        $session = AttendanceSession::query()->sole();
        $this->assertSame('valid', $session->status);
        $this->assertSame($s['shift']->work_date->toDateString(), $session->work_date->toDateString());
        $this->assertSame($s['end']->addHours(8)->format('Y-m-d H:i:s'),
            $session->clock_out_at_utc->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('attendance_punches', 2);
    }

    public function test_overdue_open_session_is_visible_but_requires_checkout_request(): void
    {
        Storage::fake('local');
        $s = $this->scenario('mobile');
        $this->travelTo($s['start']);
        $this->actingAs($s['user'])->post(route('attendance.punch'),
            $this->payload($s['shift'], 'in'))->assertRedirect()->assertSessionHasNoErrors();

        // The shift is no longer in the regular yesterday/tomorrow listing.
        $this->travelTo($s['end']->addDays(3));
        $url = route('attendance.capture', [
            'shiftAssignment' => $s['shift']->id, 'type' => 'out',
        ]);
        $this->get(route('attendance.index'))->assertOk()
            ->assertSeeText('Request Clock Out')->assertDontSee($url);
        $this->get($url)->assertRedirect(route('attendance.cases', ['checkout' => AttendanceSession::query()->sole()->id]));
        $this->post(route('attendance.punch'), $this->payload($s['shift'], 'out'))
            ->assertSessionHasErrors('shift');
        $session = AttendanceSession::query()->sole();
        $this->assertNull($session->clock_out_at_utc);
        $this->assertSame('open',$session->status);
        $this->assertDatabaseCount('attendance_punches', 1);
        $this->get(route('attendance.cases',['checkout'=>$session->id]))->assertOk()
            ->assertSee('data-reopen="true"',false)->assertSee('value="missing_out" selected',false);
    }

    public function test_transferred_ms_employee_can_resolve_old_punch_only_through_original_team_lead(): void
    {
        Storage::fake('local');
        \Illuminate\Support\Facades\Mail::fake();
        config(['company_policy.enabled' => true, 'workflow_mail.enabled' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 09:00', 'Asia/Jakarta'));
        $old = $this->scenario('ms');
        $other = $this->scenario('mobile', 2);
        $lead = User::factory()->create(['role' => 'team_lead', 'is_active' => true]);
        $lead->leadTeams()->attach($old['team']);
        $newLead = User::factory()->create(['role' => 'team_lead', 'is_active' => true]);
        $newLead->leadTeams()->attach($other['team']);
        $this->travelTo($old['start']);
        $this->actingAs($old['user'])->post(route('attendance.punch'), $this->payload($old['shift'], 'in'))
            ->assertSessionHasNoErrors();
        $session = AttendanceSession::query()->sole();
        $capture = route('attendance.capture', ['shiftAssignment' => $old['shift']->id, 'type' => 'out']);
        $form = route('attendance.cases', ['checkout' => $session->id]);
        $this->travelTo($old['end']);
        $this->post(route('attendance.punch'), $this->payload($old['shift'], 'out', -6.24, 106.84513) + ['unpaid_break_minutes' => 30],
            ['Accept' => 'application/json'])->assertJsonValidationErrors('latitude');

        $old['employee']->currentMembership()->update(['ended_at' => now()]);
        $old['employee']->memberships()->create(['team_id' => $other['team']->id, 'started_at' => now()]);
        // Even before expiry a transfer cannot turn a worksite punch into a mobile punch.
        $this->get(route('attendance.index'))->assertOk()->assertSee($form)->assertDontSee($capture);
        $this->get($capture)->assertRedirect($form);
        $this->post(route('attendance.punch'), $this->payload($old['shift'], 'out') + ['unpaid_break_minutes' => 30],
            ['Accept' => 'application/json'])->assertJsonValidationErrors('shift');

        $this->travelTo(CarbonImmutable::parse('2026-12-22 15:18', 'Asia/Jakarta'));
        $this->actingAs($other['user'])->get($capture)->assertForbidden();
        $this->get($form)->assertNotFound();
        $this->actingAs($old['user'])->get($capture)->assertRedirect($form);
        $this->get($form)->assertOk()->assertSee('data-reopen="true"', false)
            ->assertSee('value="missing_out" selected', false)->assertSee('value="2026-12-17"', false)
            ->assertSee('name="checkout_session_id" value="'.$session->id.'"', false);
        $data = ['employee_id' => $old['employee']->id, 'kind' => 'missing_out',
            'work_date' => '2026-12-17', 'reason' => 'Outside original worksite',
            'claimed_out' => '2026-12-17T16:30', 'unpaid_break_minutes' => 30];
        $this->post(route('attendance.cases.store'), $data + ['checkout_session_id' => $session->id + 1],
            ['Accept' => 'application/json'])->assertJsonValidationErrors('workflow');
        $this->post(route('attendance.cases.store'), $data + ['checkout_session_id' => $session->id])
            ->assertRedirect()->assertSessionHasNoErrors();

        $case = \App\Models\AttendanceCase::query()->sole();
        $this->assertEquals($old['team']->id, $case->team_id);
        $this->assertEquals($old['shift']->id, $case->shift_assignment_id);
        $this->assertDatabaseHas('workflow_mail', ['source'=>'attendance','record_id'=>$case->id,'user_id'=>$lead->id,'audience'=>'approver']);
        $this->assertDatabaseMissing('workflow_mail', ['source'=>'attendance','record_id'=>$case->id,'user_id'=>$newLead->id]);
        $this->get(route('attendance.index'))->assertSeeText('Request pending')->assertDontSee($form);
        $this->get($form)->assertOk()->assertDontSee('data-reopen="true"', false);
        $this->post(route('attendance.cases.decide', $case), ['action'=>'approve'])->assertForbidden();
        $this->actingAs($newLead)->post(route('attendance.cases.decide', $case), ['action'=>'approve'])->assertForbidden();
        $this->assertSame('open', $session->fresh()->status);
        $this->actingAs($lead)->post(route('attendance.cases.decide', $case), ['action'=>'approve'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $session->refresh();
        $this->assertSame('corrected', $session->status);
        $this->assertSame(480, (int) $session->effective_minutes);
        $this->assertNull($session->clock_out_at_utc);
        $this->assertSame(1, $session->punches()->count());
        $this->assertSame('ms', $session->policy_type);
        $this->assertEquals($old['team']->id, $session->team_id);

        $next = ShiftAssignment::create([
            'employee_id'=>$old['employee']->id, 'team_id'=>$other['team']->id,
            'shift_template_id'=>$other['template']->id, 'work_date'=>'2026-12-22',
            'timezone'=>'Asia/Jakarta', 'policy_type'=>'mobile', 'status'=>'scheduled',
            'starts_at_utc'=>'2026-12-22 01:00:00', 'ends_at_utc'=>'2026-12-22 09:00:00',
        ]);
        $this->actingAs($old['user'])->post(route('attendance.punch'), $this->payload($next, 'in'))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attendance_sessions', ['shift_assignment_id'=>$next->id, 'status'=>'open']);
    }

    public function test_missing_in_for_overnight_shift_after_transfer_needs_original_lead_and_never_invents_evidence(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        config(['company_policy.enabled' => true, 'workflow_mail.enabled' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-19 09:00', 'Asia/Jakarta'));
        $s = $this->scenario('ms', 1, '16:00', '01:00');
        $mobile = $this->scenario('mobile', 2);
        $lead = User::factory()->create(['role'=>'team_lead', 'is_active'=>true]);
        $lead->leadTeams()->attach($s['team']);
        $other = User::factory()->create(['role'=>'team_lead', 'is_active'=>true]);
        $other->leadTeams()->attach($mobile['team']);
        $s['team']->update(['group_leader_id'=>$other->id]);
        $s['employee']->currentMembership()->update(['ended_at'=>now()]);
        $s['employee']->memberships()->create(['team_id'=>$mobile['team']->id, 'started_at'=>now()]);
        $capture = route('attendance.capture', ['shiftAssignment'=>$s['shift']->id, 'type'=>'in']);
        $form = route('attendance.cases', ['checkin'=>$s['shift']->id]);
        $submit = route('attendance.cases.store');
        $data = ['kind'=>'missing_in', 'employee_id'=>$s['employee']->id, 'checkin_shift_id'=>$s['shift']->id,
            'work_date'=>'2026-12-22', 'reason'=>'Capture unavailable after transfer',
            'claimed_in'=>'2026-12-22T15:55', 'claimed_out'=>'2026-12-23T01:05', 'unpaid_break_minutes'=>60];

        $this->travelTo($s['end']->addHours(2));
        $this->actingAs($s['user'])->postJson($submit, $data)->assertJsonValidationErrors('workflow');
        $this->travelTo(CarbonImmutable::parse('2026-12-23 08:00', 'Asia/Jakarta'));
        $this->actingAs($mobile['user'])->get($form)->assertNotFound();
        $this->get($capture)->assertForbidden();
        $this->postJson($submit, $data)->assertJsonValidationErrors('workflow');
        $this->actingAs($s['user'])->get(route('attendance.index'))->assertSee($form)->assertSeeText('Request Clock In');
        $this->get($capture)->assertRedirect($form);
        $this->get($form)->assertOk()->assertSee('data-reopen="true"', false)
            ->assertSee('value="missing_in" selected', false)->assertSee('value="2026-12-22"', false);
        $this->post($submit, $data)->assertRedirect()->assertSessionHasNoErrors();
        $case = AttendanceCase::query()->sole();
        $this->assertEquals($s['team']->id, $case->team_id);
        $this->assertDatabaseCount('attendance_sessions', 0);
        $this->assertDatabaseHas('workflow_mail', ['source'=>'attendance','record_id'=>$case->id,'user_id'=>$lead->id,'audience'=>'approver']);
        $this->assertDatabaseMissing('workflow_mail', ['source'=>'attendance','record_id'=>$case->id,'user_id'=>$other->id]);
        (new \App\Jobs\SendWorkflowDigest($lead->id,'approvals'))->handle(app(\App\Domain\Notifications\WorkflowMail::class));
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\WorkflowDigest::class, function ($mail) use ($lead) {
            $mail->build();
            return $mail->hasTo($lead->email) && $mail->hasFrom('noreply@metrotech.id');
        });
        $this->get(route('attendance.index'))->assertSeeText('Request pending')->assertDontSee($form);
        $this->get($form)->assertDontSee('data-reopen="true"', false);
        $this->postJson($submit, $data)->assertJsonValidationErrors('workflow');
        $decide = route('attendance.cases.decide', $case);
        $this->post($decide, ['action'=>'approve'])->assertForbidden();
        $this->actingAs($other)->post($decide, ['action'=>'approve'])->assertForbidden();
        $this->assertSame(0, app(\App\Domain\Workflows\PendingTasks::class)->summary($other)['counts']['attendance']);
        $this->assertDatabaseCount('attendance_sessions', 0);
        $this->actingAs($lead)->post($decide, ['action'=>'approve'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($decide, ['action'=>'approve'])->assertForbidden();
        $session = AttendanceSession::query()->sole();
        $this->assertTrue($session->isManualEntry());
        $this->assertSame('2026-12-22', $session->work_date->toDateString());
        $this->assertSame('ms', $session->policy_type);
        $this->assertEquals($s['team']->id, $session->team_id);
        $this->assertSame('2026-12-22 08:55', $session->clock_in_at_utc->utc()->format('Y-m-d H:i'));
        $this->assertSame('2026-12-22 18:05', $session->clock_out_at_utc->utc()->format('Y-m-d H:i'));
        $this->assertSame(490, (int) $session->effective_minutes);
        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertDatabaseHas('master_audit_logs', ['entity'=>'attendance_sessions','record_id'=>$session->id,'action'=>'manual_attendance_approved']);
        $this->get(route('attendance.review'))->assertSeeText('Approved manual entry')->assertSeeText('No device punches');
        $this->actingAs($s['user'])->get(route('attendance.index'))->assertSeeText('Approved manual entry')->assertDontSee($form);
    }

    public function test_missing_in_rechecks_dates_roster_and_session_before_approval(): void
    {
        config(['company_policy.enabled'=>false]);
        $s = $this->scenario('mobile');
        $this->travelTo($s['end']->addHours(2)->addSecond());
        $submit = route('attendance.cases.store');
        $date = $s['shift']->work_date->toDateString();
        $data = ['kind'=>'missing_in', 'employee_id'=>$s['employee']->id, 'work_date'=>$date,
            'reason'=>'Phone unavailable', 'claimed_in'=>$date.'T08:00', 'claimed_out'=>$date.'T16:00', 'unpaid_break_minutes'=>30];
        $this->actingAs($s['user'])->postJson($submit, $data)->assertJsonValidationErrors('workflow');
        $lead = User::factory()->create(['role'=>'team_lead', 'is_active'=>true]);
        $lead->leadTeams()->attach($s['team']);
        foreach ([
            ['checkin_shift_id'=>$s['shift']->id+1], ['claimed_in'=>null], ['claimed_out'=>null],
            ['unpaid_break_minutes'=>480], ['claimed_out'=>$date.'T19:00'], ['claimed_out'=>$date.'T07:55'],
            ['claimed_in'=>$date.'T17:00', 'claimed_out'=>$date.'T17:30'],
        ] as $invalid) {
            $this->postJson($submit, $invalid + $data)->assertJsonValidationErrors('workflow');
        }
        $this->assertDatabaseCount('attendance_cases', 0);
        $this->post($submit, $data)->assertSessionHasNoErrors();
        $case = AttendanceCase::query()->sole();
        $decide = route('attendance.cases.decide', $case);
        $s['shift']->update(['ends_at_utc'=>$s['end']->addMinutes(30)]);
        $this->actingAs($lead)->postJson($decide, ['action'=>'approve'])->assertJsonValidationErrors('workflow');
        $this->assertDatabaseCount('attendance_sessions', 0);
        $s['shift']->update(['ends_at_utc'=>$s['end']]);
        AttendanceSession::create(['employee_id'=>$s['employee']->id, 'team_id'=>$s['team']->id,
            'shift_assignment_id'=>$s['shift']->id, 'work_date'=>$date, 'policy_type'=>'mobile',
            'timezone'=>'Asia/Jakarta', 'clock_in_at_utc'=>$s['start'], 'status'=>'open']);
        $this->postJson($decide, ['action'=>'approve'])->assertJsonValidationErrors('workflow');
        $this->post($decide, ['action'=>'reject', 'note'=>'Existing attendance found'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $case->fresh()->status);
        $this->assertSame('open', AttendanceSession::query()->sole()->status);
    }

    public function test_current_shift_transfer_guides_employee_to_hr_until_mobile_roster_is_saved(): void
    {
        Storage::fake('local');
        config(['company_policy.enabled'=>true]);
        $s = $this->scenario('ms', 1, '16:00', '01:00');
        $mobile = $this->scenario('mobile', 2);
        $lead = User::factory()->create(['role'=>'team_lead', 'is_active'=>true]);
        $lead->leadTeams()->attach($mobile['team']);
        $s['employee']->currentMembership()->update(['ended_at'=>now()]);
        $s['employee']->memberships()->create(['team_id'=>$mobile['team']->id,'started_at'=>now()]);
        $this->travelTo($s['start']->subHour());
        $capture = route('attendance.capture', ['shiftAssignment'=>$s['shift']->id, 'type'=>'in']);
        $this->actingAs($s['user'])->get(route('attendance.index'))->assertDontSee($capture)->assertSeeText('Ask HR to update shift');
        $this->get($capture)->assertRedirect(route('attendance.index'))->assertSessionHasErrors('shift');
        $this->post(route('attendance.punch'), $this->payload($s['shift'], 'in'))->assertSessionHasErrors('shift');
        $hr = User::factory()->create(['role'=>'hr_admin','is_active'=>true]);
        $this->actingAs($hr)->post(route('roster-planner.save'), [
            'team'=>$mobile['team']->id, 'employee_id'=>$s['employee']->id,
            'month'=>$s['shift']->work_date->format('Y-m'), 'work_date'=>$s['shift']->work_date->toDateString(),
            'code'=>'SHIFT_'.$s['template']->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $case = AttendanceCase::where('kind','schedule')->sole();
        $this->assertSame('ms', $s['shift']->fresh()->policy_type);
        $this->actingAs($lead)->post(route('attendance.cases.decide', $case), ['action'=>'approve'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('mobile', $s['shift']->fresh()->policy_type);
        $this->assertNull($s['shift']->fresh()->worksite_id);
        $this->actingAs($s['user'])->get($capture)->assertOk();
        $this->post(route('attendance.punch'), $this->payload($s['shift'], 'in', -6.24, 106.84513))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attendance_sessions', ['shift_assignment_id'=>$s['shift']->id, 'policy_type'=>'mobile', 'status'=>'open']);
    }

    public function test_ms_rejects_outside_geofence_and_poor_accuracy_before_creating_session(): void
    {
        Storage::fake('local');
        $s = $this->scenario();
        $this->travelTo($s['start']);
        $this->actingAs($s['user']);
        $this->post(route('attendance.punch'),
            $this->payload($s['shift'],'in',-6.24,106.84513))
            ->assertSessionHasErrors('latitude');
        $this->post(route('attendance.punch'),
            $this->payload($s['shift'],'in',-6.21462,106.84513,200))
            ->assertSessionHasErrors('latitude');
        $this->assertDatabaseCount('attendance_sessions', 0);
        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles('attendance'));
    }

    public function test_duplicate_in_out_without_in_and_outside_window_are_rejected(): void
    {
        Storage::fake('local');
        $s = $this->scenario();
        $this->travelTo($s['start']->subHours(3));
        $this->actingAs($s['user']);
        $this->post(route('attendance.punch'),$this->payload($s['shift'],'in'))
            ->assertSessionHasErrors('shift');
        $this->travelTo($s['start']);
        $this->post(route('attendance.punch'),$this->payload($s['shift'],'out'))
            ->assertSessionHasErrors('shift');
        $this->post(route('attendance.punch'),$this->payload($s['shift'],'in'))->assertRedirect();
        $this->post(route('attendance.punch'),$this->payload($s['shift'],'in'))
            ->assertSessionHasErrors('shift');
        $this->assertDatabaseCount('attendance_sessions', 1);
        $this->assertDatabaseCount('attendance_punches', 1);
    }

    public function test_unauthorized_cross_employee_and_invalid_photo_are_denied(): void
    {
        Storage::fake('local');
        $a = $this->scenario('ms',1);
        $b = $this->scenario('ms',2);
        $this->travelTo($a['start']);
        $this->actingAs($a['user']);
        $this->post(route('attendance.punch'),$this->payload($b['shift'],'in'))
            ->assertForbidden();
        $payload = $this->payload($a['shift'],'in');
        unset($payload['selfie']);
        $this->post(route('attendance.punch'),$payload)->assertSessionHasErrors('selfie');

        $payload = $this->payload($a['shift'],'in');
        $payload['position_time_ms'] = CarbonImmutable::now('UTC')->subMinutes(5)->getTimestampMs();
        $this->post(route('attendance.punch'),$payload)->assertSessionHasErrors('position_time_ms');
        $this->assertDatabaseCount('attendance_sessions',0);
    }

    public function test_evidence_and_records_follow_employee_team_and_management_scopes(): void
    {
        Storage::fake('local');
        $a = $this->scenario('ms',1);
        $b = $this->scenario('ms',2);
        $this->travelTo($a['start']);
        $this->actingAs($a['user'])->post(route('attendance.punch'),$this->payload($a['shift'],'in'))->assertRedirect();
        $this->actingAs($b['user'])->post(route('attendance.punch'),$this->payload($b['shift'],'in'))->assertRedirect();
        $proofA = AttendanceSession::query()->where('employee_id',$a['employee']->id)->firstOrFail()->punches()->firstOrFail();

        $this->actingAs($b['user'])->get(route('attendance.evidence',$proofA))->assertForbidden();
        $this->get(route('attendance.review'))->assertForbidden();

        $lead = User::factory()->create(['role'=>'team_lead','is_active'=>true]);
        $lead->leadTeams()->sync([$a['team']->id]);
        $this->actingAs($lead)->get(route('attendance.review'))
            ->assertOk()->assertSeeText('Engineer 1')->assertDontSeeText('Engineer 2')
            ->assertSee('data-view-evidence', false)->assertSee('evidence-photo', false)
            ->assertDontSee($proofA->evidence_private_path);
        $this->assertStringContainsString(route('attendance.evidence', $proofA),
            str_replace('\\/', '/', $this->get(route('attendance.review'))->getContent()));
        $this->get(route('attendance.evidence',$proofA))->assertOk();

        $hr = User::factory()->create(['role'=>'hr_admin','is_active'=>true]);
        $this->actingAs($hr)->get(route('attendance.review'))->assertOk()
            ->assertSeeText('Engineer 1')->assertSeeText('Engineer 2');
        $this->get(route('attendance.evidence',$proofA))->assertOk();
    }

    public function test_pruning_deletes_private_photos_after_30_days_but_retains_punch_metadata(): void
    {
        Storage::fake('local');
        $s = $this->scenario('mobile');
        $this->travelTo($s['start']);
        $this->actingAs($s['user'])->post(route('attendance.punch'),
            $this->payload($s['shift'],'in'))->assertRedirect();
        $proof = AttendancePunch::query()->sole();
        $path = $proof->evidence_private_path;
        Storage::disk('local')->assertExists($path);

        $this->travelTo($s['start']->addDays(31));
        $this->artisan('hrm:prune-attendance-evidence', ['--dry-run'=>true])->assertSuccessful();
        Storage::disk('local')->assertExists($path);
        $this->artisan('hrm:prune-attendance-evidence')->assertSuccessful();
        Storage::disk('local')->assertMissing($path);
        $this->assertSame('expired',$proof->fresh()->evidence_private_path);
        $this->assertNotEmpty($proof->fresh()->evidence_sha256);
        $this->get(route('attendance.evidence',$proof))->assertNotFound();
    }
    public function test_employees_across_teams_can_capture_and_punch_without_pilot_activation(): void
    {
        Storage::fake('local');
        // Old deployment settings must not keep employees locked out after upgrading.
        config()->set('attendance.pilot_enabled', false);
        config()->set('attendance.pilot_emails', []);

        foreach (['ms', 'mobile'] as $index => $policy) {
            $s = $this->scenario($policy, $index + 10);
            $this->travelTo($s['start']);
            $this->actingAs($s['user']);
            $this->get(route('attendance.index'))->assertOk()
                ->assertSeeText('Clock In')
                ->assertDontSeeText('Attendance pilot is disabled');
            $this->get(route('attendance.capture', [
                'shiftAssignment' => $s['shift']->id, 'type' => 'in',
            ]))->assertOk();
            $this->post(route('attendance.punch'), $this->payload($s['shift'], 'in'))
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertDatabaseHas('attendance_sessions', [
                'employee_id' => $s['employee']->id,
                'shift_assignment_id' => $s['shift']->id,
                'status' => 'open',
            ]);
            $this->travelTo($s['end']);
            $this->get(route('attendance.capture', [
                'shiftAssignment' => $s['shift']->id, 'type' => 'out',
            ]))->assertOk();
            $this->post(route('attendance.punch'), $this->payload($s['shift'], 'out'))
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertDatabaseHas('attendance_sessions', [
                'employee_id' => $s['employee']->id,
                'shift_assignment_id' => $s['shift']->id,
                'status' => 'valid',
            ]);
        }
        $this->assertDatabaseCount('attendance_sessions', 2);
        $this->assertDatabaseCount('attendance_punches', 4);
    }

    public function test_dedicated_capture_screen_is_fullscreen_pwa_and_linked_from_attendance(): void
    {
        $s = $this->scenario('ms');
        $this->travelTo($s['start']);
        $this->actingAs($s['user']);

        $url = route('attendance.capture', [
            'shiftAssignment' => $s['shift']->id, 'type' => 'in',
        ]);
        $this->get(route('attendance.index'))->assertOk()
            ->assertSee($url)
            ->assertDontSee('data-start-attendance')
            ->assertDontSee('attendance-dialog');

        $this->get($url)->assertOk()
            ->assertSeeText('Clock In')
            ->assertSeeText('Test Worksite 1')
            ->assertSee('attendance-capture.css')
            ->assertSee('attendance-capture.js')
            ->assertSee('manifest.webmanifest')
            ->assertSee('viewport-fit=cover')
            ->assertSee('id="capture-map"', false)
            ->assertSee('id="capture-camera"', false)
            ->assertSee('id="capture-submit"', false)
            ->assertSee('id="capture-menu-toggle"', false)
            ->assertSee('data-policy="ms"', false)
            ->assertDontSee('attendance-dialog');

        $css = file_get_contents(public_path('assets/attendance-capture.css'));
        $this->assertStringContainsString('100dvh', $css);
        $this->assertStringContainsString('overflow:hidden', $css);
        $this->assertStringContainsString('safe-area-inset-bottom', $css);
        // MapLibre's stylesheet loads after ours and sets position:relative.
        // Keep a stronger selector and explicit dimensions so the map cannot collapse.
        $this->assertMatchesRegularExpression(
            '/\.capture-screen\s+\.capture-map\s*\{[^}]*position:absolute;[^}]*width:100%;[^}]*height:100%;/',
            $css
        );
        $js = file_get_contents(public_path('assets/attendance-capture.js'));
        $this->assertStringContainsString("getCurrentPosition", $js);
        $this->assertStringContainsString("captureImage", $js);
        $this->assertStringContainsString("new FormData()", $js);
        $this->assertStringNotContainsString("input type=\"file\"", $js);
    }

    public function test_capture_screen_is_denied_for_other_user_and_invalid_window(): void
    {
        $a = $this->scenario('ms', 1);
        $b = $this->scenario('ms', 2);
        $this->travelTo($a['start']);

        $url = route('attendance.capture', [
            'shiftAssignment' => $a['shift']->id, 'type' => 'in',
        ]);
        $this->actingAs($b['user'])->get($url)->assertForbidden();
        $this->actingAs($a['user']);
        $this->get(route('attendance.capture', [
            'shiftAssignment' => $a['shift']->id, 'type' => 'out',
        ]))->assertForbidden(); // no Clock In exists
        $this->travelTo($a['start']->subHours(3));
        $this->get($url)->assertForbidden(); // early window
    }

    public function test_capture_screen_clock_out_requires_open_session_and_preserves_work_date(): void
    {
        Storage::fake('local');
        $s = $this->scenario('mobile');
        $this->travelTo($s['start']);
        $this->actingAs($s['user'])->post(route('attendance.punch'),
            $this->payload($s['shift'], 'in'))->assertRedirect();

        $this->get(route('attendance.capture', [
            'shiftAssignment' => $s['shift']->id, 'type' => 'out',
        ]))->assertOk()
            ->assertSeeText('Clock Out')
            ->assertSee('data-policy="mobile"', false);
    }

    public function test_one_tap_ajax_punch_returns_json_without_consuming_success_flash(): void
    {
        Storage::fake('local');
        $s = $this->scenario('mobile');
        $this->travelTo($s['start']);
        $this->actingAs($s['user'])->post(route('attendance.punch'),
            $this->payload($s['shift'], 'in'),
            ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJson([
                'ok' => true,
                'redirect' => route('attendance.index'),
                'status' => 'open',
            ]);

        $this->get(route('attendance.index'))->assertOk()
            ->assertSeeText('Clock In recorded at server time');
        $this->assertDatabaseCount('attendance_sessions', 1);
        $this->assertDatabaseCount('attendance_punches', 1);
    }

    public function test_pwa_manifest_does_not_include_offline_cache_of_private_evidence(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/my/attendance', $manifest['start_url']);
        $this->assertFileDoesNotExist(public_path('service-worker.js'));
    }


    public function test_early_overnight_presence_is_visible_before_checkout_on_local_clock_in_date(): void
    {
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-12 12:00', 'Asia/Jakarta'));
        $s = $this->scenario('ms', 1, '00:00', '08:00');
        $this->travelTo($s['start']->subMinutes(30));
        $this->actingAs($s['user'])->post(route('attendance.punch'), $this->payload($s['shift'], 'in'))->assertSessionHasNoErrors();
        $this->get(route('attendance.index'))->assertOk()->assertSeeText('1 clock-ins this week')->assertSeeText('14 Dec 2026');
        $day = CarbonImmutable::today('Asia/Jakarta');
        $stats = app(\App\Support\AttendanceDashboard::class);
        $this->assertSame(1, $stats->forPeriod('today', $day, $day)['attendanceTrend'][0]['present']);
        $this->travelTo($s['end']);
        $this->post(route('attendance.punch'), $this->payload($s['shift'], 'out'))->assertSessionHasNoErrors();
        $this->assertSame('2026-12-15', AttendanceSession::sole()->work_date->toDateString());
        $series = collect($stats->forPeriod('month', $day->addDay(), $day)['attendanceTrend'])->keyBy('date');
        $this->assertSame(1, $series['2026-12-14']['present']);
        $this->assertSame(0, $series['2026-12-15']['present']);
        $hr = User::factory()->create(['role'=>'hr_admin','is_active'=>true]);
        $this->actingAs($hr)->get(route('attendance.review', ['week'=>'2026-12-14']))->assertOk()->assertSeeText('14 Dec 2026');
    }

    public function test_hr_transfer_syncs_mobile_without_touching_an_open_session(): void
    {
        Storage::fake('local');
        $s = $this->scenario('ms', 1, '16:00', '01:00');
        $mobile = $this->scenario('mobile', 2);
        $next = $s['shift']->replicate();
        $next->work_date = $s['shift']->work_date->copy()->addDay();
        $next->starts_at_utc = $s['start']->addDay();
        $next->ends_at_utc = $s['end']->addDay();
        $next->save();
        $this->travelTo($s['start']);
        $this->actingAs($s['user'])->post(route('attendance.punch'), $this->payload($s['shift'], 'in'))->assertSessionHasNoErrors();
        $hr = User::factory()->create(['role'=>'hr_admin','is_active'=>true]);
        $this->actingAs($hr)->patch(route('employees.update', $s['employee']), [
            ...$s['employee']->only('employee_number','full_name','position_id','work_email'),
            'team_id'=>$mobile['team']->id, 'is_active'=>1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('ms', $s['shift']->fresh()->policy_type);
        $this->assertSame('mobile', $next->fresh()->policy_type);
        $this->assertNull($next->fresh()->worksite_id);
        $this->assertTrue($next->fresh()->starts_at_utc->eq($s['start']->addDay()));
        $this->delete(route('shift-templates.destroy', $s['template']))->assertSessionHasNoErrors();
        $this->assertSame('scheduled', $s['shift']->fresh()->status);
        $this->assertSame('SHIFT1', $s['shift']->fresh()->shiftTemplate->code);
        $this->assertSame('cancelled', $next->fresh()->status);
        $this->assertDatabaseHas('roster_day_marks',['employee_id'=>$s['employee']->id,'mark'=>'oncall']);
        $this->assertSoftDeleted($s['template']);
        $this->actingAs($s['user'])->get(route('my.schedule',['week'=>$next->work_date->toDateString()]))->assertOk()->assertSeeText('ONCALL');
    }

    public function test_delete_requires_hr_and_preserves_lead_approval_for_oncall(): void
    {
        config(['company_policy.enabled'=>true]);
        $s = $this->scenario();
        $url = route('shift-templates.destroy', $s['template']);
        $this->actingAs($s['user'])->delete($url)->assertForbidden();
        $hr = User::factory()->create(['role'=>'hr_admin','is_active'=>true]);
        $lead = User::factory()->create(['role'=>'team_lead','is_active'=>true]);
        $lead->leadTeams()->attach($s['team']);
        $this->actingAs($hr)->delete($url)->assertSessionHasNoErrors();
        $this->assertSame('scheduled',$s['shift']->fresh()->status);
        $case = AttendanceCase::where('kind','schedule')->sole();
        $this->assertSame('ONCALL', $case->proposed_roster['code']);
        $this->actingAs($lead)->post(route('attendance.cases.decide', $case), ['action'=>'approve'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled',$s['shift']->fresh()->status);
        $this->assertDatabaseHas('roster_day_marks',['employee_id'=>$s['employee']->id,'mark'=>'oncall']);
    }

    public function test_single_person_face_pilot_requires_real_server_proof_and_preserves_legacy_photos(): void
    {
        Storage::fake('local');
        config(['attendance.face_pilot'=>true, 'attendance.face_key'=>base64_encode(random_bytes(32))]);
        $s = $this->scenario();
        $other = $this->scenario('mobile', 2);
        $hr = User::factory()->create(['role'=>'hr_admin','is_active'=>true]);
        $this->travelTo($s['start']);
        $url = route('face.manage', $s['employee']);
        $this->actingAs($s['user'])->post($url, ['action'=>'authorize'])->assertForbidden();
        $this->actingAs($hr)->post($url, ['action'=>'authorize'])->assertSessionHasNoErrors();
        $this->post(route('face.manage', $other['employee']), ['action'=>'authorize'])->assertSessionHasErrors('face');
        $this->actingAs($other['user'])->postJson(route('face.challenge'), ['purpose'=>'enroll'])->assertForbidden();
        $this->post(route('attendance.punch'), $this->payload($other['shift'], 'in'))->assertSessionHasNoErrors();
        $this->assertSame('photo', AttendancePunch::sole()->evidence_type);

        $vector = array_fill(0,128,0.0);
        $vector[0] = 1;
        $result = ['screened'=>true,'model'=>'sface-2021dec-yunet-2023mar-v1','vectors'=>array_fill(0,7,$vector)];
        $wrong = $result;
        $wrong['vectors'][4][0] = -1;
        \Illuminate\Support\Facades\Http::fake(['http://face:8090/*'=>\Illuminate\Support\Facades\Http::sequence()
            ->push(['vectors'=>array_fill(0,9,$vector)] + $result)->push($wrong)->push($result)->push($result)->push($result)]);
        $this->actingAs($s['user'])->get(route('my.profile'))->assertOk()->assertSeeText('Register face');
        // Laravel's JSON test client does not carry a session cookie by default.
        $this->withCredentials()->withCookie(config('session.cookie'), \Illuminate\Support\Str::random(40));
        $challenge = fn ($type) => $this->postJson(route('face.challenge'),['purpose'=>$type,
            'shift_assignment_id'=>$type === 'enroll' ? null : $s['shift']->id])->assertOk()->json('id');
        $frames = fn ($count = 7) => array_map(fn () => UploadedFile::fake()->image('f.jpg',320,320),range(1,$count));
        $this->postJson(route('face.enroll'), ['challenge'=>$challenge('enroll'), 'acknowledge'=>1, 'frames'=>$frames(9)])->assertOk();
        $ciphertext = \Illuminate\Support\Facades\DB::table('employee_face_profiles')->value('embedding_encrypted');
        $this->assertNotEmpty($ciphertext);
        $this->assertNotSame(pack('g*', ...$vector),$ciphertext);
        $this->postJson(route('face.challenge'), ['purpose'=>'enroll'])->assertForbidden();
        $this->get(route('attendance.capture', ['shiftAssignment'=>$s['shift'],'type'=>'in']))->assertOk()->assertSee('data-face-url');
        $punch = route('attendance.punch');
        $payload = $this->payload($s['shift'],'in');
        $this->postJson($punch,$payload)->assertUnprocessable();
        unset($payload['selfie']);
        $payload['similarity_score']=1;
        $payload['liveness_passed']=true;
        $this->postJson($punch,$payload)->assertUnprocessable();
        $id = $challenge('in');
        $this->postJson($punch,$payload+['challenge'=>$id,'frames'=>$frames()])->assertUnprocessable()->assertJsonValidationErrors('face');
        $this->postJson($punch,$payload+['challenge'=>$id,'frames'=>$frames()])->assertUnprocessable();
        $this->postJson($punch,['latitude'=>0]+$payload+['challenge'=>$challenge('in'),'frames'=>$frames()])
            ->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->assertDatabaseMissing('attendance_sessions',['employee_id'=>$s['employee']->id]);
        $this->postJson($punch,$payload+['challenge'=>$challenge('in'),'frames'=>$frames()])->assertOk();
        $this->travelTo($s['end']);
        $out = $this->payload($s['shift'],'out');
        unset($out['selfie']);
        $this->postJson($punch,$out+['challenge'=>$challenge('out'),'frames'=>$frames()])->assertOk();
        $this->assertSame(2,AttendancePunch::where('evidence_type','face_verification')->whereNull('evidence_private_path')->count());
        $this->assertCount(1, Storage::disk('local')->allFiles('attendance'));
        $this->assertSame(2,\Illuminate\Support\Facades\DB::table('attendance_face_verifications')->where('result','recorded')->count());
        $this->actingAs($hr)->get(route('attendance.review'))->assertOk()->assertDontSee($ciphertext);
        $this->post($url,['action'=>'revoke'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('employee_face_profiles',0);
    }

    public function test_face_trial_is_single_account_only_and_cannot_create_attendance(): void
    {
        $s = $this->scenario();
        $other = $this->scenario('mobile', 2);
        $hr = User::factory()->create(['role'=>'hr_admin', 'is_active'=>true]);
        $this->travelTo($s['start']);
        config(['attendance.face_pilot'=>true, 'attendance.face_key'=>base64_encode(random_bytes(32)),
            'attendance.face_threshold'=>0.48, 'attendance.face_trial_account'=>null]);
        $manage = route('face.manage', $s['employee']);
        $this->actingAs($hr)->post($manage, ['action'=>'authorize'])->assertSessionHasNoErrors();
        $this->actingAs($s['user'])->withCredentials()->withCookie(config('session.cookie'), \Illuminate\Support\Str::random(40));
        $vector = array_fill(0, 128, 0.0);
        $vector[0] = 1.0;
        $ok = ['screened'=>true,'model'=>'sface-2021dec-yunet-2023mar-v1', 'vectors'=>array_fill(0, 7, $vector)];
        $wrong = $ok;
        // Six perfect frames must not compensate for one below the configured threshold.
        $wrong['vectors'][3][0] = 0.47;
        $wrong['vectors'][3][1] = sqrt(1 - 0.47 ** 2);
        \Illuminate\Support\Facades\Http::fake(['http://face:8090/*'=>\Illuminate\Support\Facades\Http::sequence()
            ->push(['vectors'=>array_fill(0,9,$vector)] + $ok)->push($wrong)->push($ok)->push(['screened'=>false] + $ok)]);
        $issue = fn ($purpose) => $this->postJson(route('face.challenge'), compact('purpose'));
        $frames = fn ($count = 7) => array_map(fn () => UploadedFile::fake()->image('f.jpg',320,320), range(1,$count));
        $this->postJson(route('face.enroll'), ['challenge'=>$issue('enroll')->assertOk()->json('id'),
            'acknowledge'=>1, 'frames'=>$frames(9)])->assertOk();
        $issue('trial')->assertForbidden();
        $this->get(route('attendance.index'))->assertDontSeeText('Test Clock In');
        config(['attendance.face_trial_account'=>$s['employee']->id.':'.$s['user']->id]);
        $this->get(route('attendance.index'))->assertOk()->assertSeeText('Test Clock In');
        $this->postJson(route('face.challenge'), ['purpose'=>'trial','shift_assignment_id'=>$s['shift']->id])->assertUnprocessable();
        $trial = route('face.trial');
        $id = $issue('trial')->assertOk()->json('id');
        $this->postJson($trial, ['challenge'=>$id,'frames'=>$frames(),'similarity_score'=>1])->assertUnprocessable();
        $this->assertDatabaseHas('attendance_face_verifications', ['id'=>$id,'result'=>'mismatch']);
        $id = $issue('trial')->assertOk()->json('id');
        $payload = $this->payload($s['shift'], 'in');
        unset($payload['selfie']);
        $this->postJson(route('attendance.punch'), $payload+['challenge'=>$id,'frames'=>$frames()])->assertUnprocessable();
        $this->postJson($trial, ['challenge'=>$id,'frames'=>$frames()])->assertExactJson(['trial_passed'=>true]);
        $this->postJson($trial, ['challenge'=>$id,'frames'=>$frames()])->assertUnprocessable();
        $again = $issue('trial')->assertOk();
        $this->assertMatchesRegularExpression('/^(CBC(LL|RR)CC|CC(LL|RR)CBC)$/', $again->json('poses'));
        $this->postJson($trial, ['challenge'=>$again->json('id'),'frames'=>$frames(),'screened'=>true])
            ->assertUnprocessable()->assertJsonValidationErrors('face');
        $this->assertDatabaseHas('attendance_face_verifications', ['id'=>$id,'purpose'=>'trial',
            'result'=>'trial_passed','shift_assignment_id'=>null,'attendance_punch_id'=>null]);
        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertDatabaseCount('attendance_sessions', 0);
        $this->actingAs($other['user'])->get(route('attendance.index'))->assertDontSeeText('Test Clock In');
        $issue('trial')->assertForbidden();
        $this->postJson($trial, [])->assertForbidden();
        $profile = \Illuminate\Support\Facades\DB::table('employee_face_profiles')->sole();
        $reset = ['action'=>'reset','profile_id'=>$profile->id];
        $this->actingAs($s['user'])->post($manage, $reset)->assertForbidden();
        $this->actingAs($hr)->post(route('face.manage',$other['employee']), $reset)->assertForbidden();
        $this->post($manage, $reset)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('employee_face_profiles', ['id'=>$profile->id]);
        $this->assertDatabaseHas('employee_face_profiles', ['employee_id'=>$s['employee']->id,
            'embedding_encrypted'=>null,'enrolled_at'=>null,'authorized_by'=>$hr->id]);
        $this->post($manage, $reset)->assertStatus(409);
        $this->actingAs($s['user'])->postJson($trial, [])->assertForbidden();
    }

    public function test_weekly_count_includes_five_early_punches_before_the_last_checkout(): void
    {
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00', 'Asia/Jakarta'));
        $s = $this->scenario('mobile', 1, '00:00', '08:00');
        $this->actingAs($s['user']);
        foreach (range(0,4) as $offset) {
            $shift = $s['shift'];
            if ($offset) {
                $shift = $shift->replicate();
                $shift->work_date = $s['shift']->work_date->copy()->addDays($offset);
                $shift->starts_at_utc = $s['start']->addDays($offset);
                $shift->ends_at_utc = $s['end']->addDays($offset);
                $shift->save();
            }
            $this->travelTo($shift->starts_at_utc->subMinutes(35));
            $this->post(route('attendance.punch'), $this->payload($shift,'in'))->assertSessionHasNoErrors();
            if ($offset < 4) {
                $this->travelTo($shift->ends_at_utc);
                $this->post(route('attendance.punch'), $this->payload($shift,'out'))->assertSessionHasNoErrors();
            }
        }
        $this->get(route('attendance.index'))->assertSeeText('5 days · 5 clock-ins this week');
        $hr = User::factory()->create(['role'=>'hr_admin','is_active'=>true]);
        $this->actingAs($hr)->get(route('attendance.review', ['employee_id'=>$s['employee']->id,'week'=>'2026-12-19']))
            ->assertOk()->assertSeeText('5 days · 5 clock-ins')->assertSeeText('Sat 19 Dec')->assertSeeText('Scheduled shift');
        $today = CarbonImmutable::today('Asia/Jakarta');
        $stats = app(\App\Support\AttendanceDashboard::class)->forPeriod('custom',$today,$today,$today->subDays(4),$today);
        $this->assertSame(5, array_sum(array_column($stats['attendanceTrend'],'present')));
    }
}
