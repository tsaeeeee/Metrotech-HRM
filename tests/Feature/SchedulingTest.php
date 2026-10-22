<?php

namespace Tests\Feature;

use App\Domain\Scheduling\ShiftClock;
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
use Tests\TestCase;

class SchedulingTest extends TestCase
{
    use RefreshDatabase;

    private function hr(): User
    {
        return User::factory()->create(['role' => 'hr_admin', 'is_active' => true]);
    }

    private function date(int $days = 2): string
    {
        return CarbonImmutable::today('Asia/Jakarta')->addDays($days)->format('Y-m-d');
    }

    private function person(string $policy = Team::POLICY_MS): array
    {
        $dept = Department::query()->create(['code' => 'OPS', 'name' => 'Operations']);
        $position = Position::query()->create(['department_id' => $dept->id, 'name' => 'Engineer']);
        $team = Team::query()->create([
            'code' => strtoupper($policy), 'name' => strtoupper($policy).' Team',
            'policy_type' => $policy, 'is_active' => true,
        ]);
        $employee = Employee::query()->create([
            'employee_number' => 'MT0001', 'full_name' => 'Demo Engineer',
            'work_email' => 'engineer@example.invalid', 'position_id' => $position->id,
        ]);
        $employee->memberships()->create(['team_id' => $team->id, 'started_at' => now()->subDay()]);

        return [$employee, $team];
    }

    private function shift(string $start = '22:00', string $end = '06:00'): ShiftTemplate
    {
        return ShiftTemplate::query()->create([
            'code' => 'SHIFT_'.str_replace(':', '', $start).'_'.str_replace(':', '', $end), 'name' => 'Test Shift',
            'start_time' => $start, 'end_time' => $end,
            'duration_minutes' => ShiftClock::minutes($start, $end),
            'is_active' => true,
        ]);
    }

    private function site(string $timezone = 'Asia/Jakarta'): Worksite
    {
        return Worksite::query()->create([
            'code' => 'DC01', 'name' => 'Test Data Center', 'latitude' => -6.2,
            'longitude' => 106.8, 'geofence_radius_m' => 150,
            'max_accuracy_m' => 100, 'timezone' => $timezone, 'is_active' => true,
        ]);
    }

    private function payload(Employee $employee, ShiftTemplate $shift, ?Worksite $site, ?string $date = null): array
    {
        return [
            'employee_id' => $employee->id,
            'shift_template_id' => $shift->id,
            'worksite_id' => $site?->id,
            'work_date' => $date ?? $this->date(),
        ];
    }

    public function test_hr_creates_day_and_overnight_shift_templates(): void
    {
        $this->actingAs($this->hr());

        $this->post(route('shift-templates.store'), [
            'code' => 'DAY', 'name' => 'Day Shift', 'start_time' => '09:00',
            'end_time' => '17:00', 'is_active' => '1',
        ])->assertRedirect(route('shift-templates.index'));

        $this->post(route('shift-templates.store'), [
            'code' => 'NIGHT', 'name' => 'Night Shift', 'start_time' => '22:00',
            'end_time' => '06:00', 'is_active' => '1',
        ])->assertRedirect(route('shift-templates.index'));

        $this->assertDatabaseHas('shift_templates', ['code' => 'DAY', 'duration_minutes' => 480]);
        $this->assertDatabaseHas('shift_templates', ['code' => 'NIGHT', 'duration_minutes' => 480]);

        $this->post(route('shift-templates.store'), [
            'code' => 'INVALID', 'name' => 'Invalid Shift', 'start_time' => '09:00',
            'end_time' => '09:00', 'is_active' => '1',
        ])->assertSessionHasErrors('end_time');

        $this->assertDatabaseCount('shift_templates', 2);
    }

    public function test_ms_team_requires_worksite_and_preserves_overnight_work_date(): void
    {
        [$employee] = $this->person('ms');
        $template = $this->shift();
        $site = $this->site();
        $this->actingAs($this->hr());

        $this->post(route('shift-assignments.store'), $this->payload($employee, $template, null))
            ->assertSessionHasErrors('worksite_id');

        $this->post(route('shift-assignments.store'), $this->payload($employee, $template, $site))
            ->assertRedirect(route('shift-assignments.index'));

        $assignment = ShiftAssignment::query()->firstOrFail();
        $this->assertSame('ms', $assignment->policy_type);
        $this->assertSame($site->id, $assignment->worksite_id);
        $this->assertSame($this->date(), $assignment->work_date->format('Y-m-d'));
        $this->assertSame($this->date().' 22:00', $assignment->starts_at_utc->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));
        $this->assertSame(CarbonImmutable::parse($this->date())->addDay()->format('Y-m-d').' 06:00', $assignment->ends_at_utc->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));
        $this->assertSame(480, intdiv($assignment->ends_at_utc->getTimestamp() - $assignment->starts_at_utc->getTimestamp(), 60));
        $this->assertDatabaseCount('master_audit_logs', 1);
    }

    public function test_mobile_team_cannot_assign_restricted_worksite(): void
    {
        [$employee] = $this->person('mobile');
        $template = $this->shift('09:00', '17:00');
        $site = $this->site();
        $this->actingAs($this->hr());

        $this->post(route('shift-assignments.store'), $this->payload($employee, $template, $site))
            ->assertSessionHasErrors('worksite_id');

        $this->post(route('shift-assignments.store'), $this->payload($employee, $template, null))
            ->assertRedirect(route('shift-assignments.index'));

        $assignment = ShiftAssignment::query()->firstOrFail();
        $this->assertNull($assignment->worksite_id);
        $this->assertSame('Asia/Jakarta', $assignment->timezone);
        $this->assertSame('mobile', $assignment->policy_type);
    }

    public function test_duplicate_same_work_date_is_rejected(): void
    {
        [$employee] = $this->person('ms');
        $template = $this->shift();
        $site = $this->site();
        $this->actingAs($this->hr());

        $this->post(route('shift-assignments.store'), $this->payload($employee, $template, $site))
            ->assertRedirect(route('shift-assignments.index'));
        $this->post(route('shift-assignments.store'), $this->payload($employee, $template, $site))
            ->assertSessionHasErrors('work_date');

        $this->assertDatabaseCount('shift_assignments', 1);
    }

    public function test_cross_midnight_overlapping_shifts_are_rejected(): void
    {
        [$employee] = $this->person('ms');
        $night = $this->shift('22:00', '06:00');
        $morning = $this->shift('05:00', '13:00');
        $site = $this->site();
        $this->actingAs($this->hr());

        $this->post(route('shift-assignments.store'), $this->payload($employee, $night, $site))
            ->assertRedirect(route('shift-assignments.index'));

        $this->post(route('shift-assignments.store'), $this->payload($employee, $morning, $site, $this->date(3)))
            ->assertSessionHasErrors('work_date');

        $this->assertDatabaseCount('shift_assignments', 1);
    }

    public function test_cancellation_preserves_record_and_allows_edit_restore(): void
    {
        [$employee] = $this->person('ms');
        $template = $this->shift();
        $site = $this->site();
        $hr = $this->hr();
        $this->actingAs($hr);

        $payload = $this->payload($employee, $template, $site);
        $this->post(route('shift-assignments.store'), $payload)
            ->assertRedirect(route('shift-assignments.index'));

        $assignment = ShiftAssignment::query()->firstOrFail();

        $this->get(route('shift-assignments.confirm-cancel', $assignment))
            ->assertOk()->assertSeeText('Confirm Cancellation');

        $this->post(route('shift-assignments.cancel', $assignment))
            ->assertRedirect();
        $this->assertSame('cancelled', $assignment->fresh()->status);
        $this->assertNotNull($assignment->fresh()->cancelled_at);
        $this->assertSame(1, ShiftAssignment::query()->count());

        $this->patch(route('shift-assignments.update', $assignment), $payload)
            ->assertRedirect();
        $this->assertSame('scheduled', $assignment->fresh()->status);
        $this->assertNull($assignment->fresh()->cancelled_at);
        $this->assertSame(3, \App\Models\MasterAuditLog::query()->where('entity', 'shift_assignments')->count());
    }

    public function test_template_hours_cannot_be_changed_after_any_assignment(): void
    {
        [$employee] = $this->person('ms');
        $template = $this->shift();
        $site = $this->site();
        $this->actingAs($this->hr());

        $this->post(route('shift-assignments.store'), $this->payload($employee, $template, $site))
            ->assertRedirect();

        $this->patch(route('shift-templates.update', $template), [
            'code' => $template->code, 'name' => 'Renamed',
            'start_time' => '23:00', 'end_time' => '07:00', 'is_active' => '1',
        ])->assertSessionHasErrors('start_time');

        $this->assertSame('22:00', $template->fresh()->start_time);
    }


    public function test_mobile_plan_shorter_than_eight_hours_is_rejected(): void
    {
        [$employee] = $this->person('mobile');
        $shortShift = $this->shift('09:00', '16:00');
        $this->actingAs($this->hr());

        $this->post(route('shift-assignments.store'), $this->payload($employee, $shortShift, null))
            ->assertSessionHasErrors('shift_template_id');

        $this->assertDatabaseCount('shift_assignments', 0);
    }

    public function test_ms_worksite_timezone_is_snapshotted_as_utc(): void
    {
        [$employee] = $this->person('ms');
        $template = $this->shift('09:00', '17:00');
        $site = $this->site('Asia/Makassar');
        $this->actingAs($this->hr());

        $this->post(route('shift-assignments.store'), $this->payload($employee, $template, $site))
            ->assertRedirect(route('shift-assignments.index'));

        $assignment = ShiftAssignment::query()->firstOrFail();
        $this->assertSame('Asia/Makassar', $assignment->timezone);
        $this->assertSame('09:00', $assignment->starts_at_utc->setTimezone('Asia/Makassar')->format('H:i'));
        $this->assertSame('01:00', $assignment->starts_at_utc->format('H:i'));
    }

    public function test_role_access_and_forms_roster_views(): void
    {
        [$employee] = $this->person('ms');
        $template = $this->shift();
        $site = $this->site();
        $hr = $this->hr();
        $this->actingAs($hr);

        $this->get(route('shift-templates.index'))->assertOk();
        $this->get(route('shift-templates.create'))->assertOk();
        $this->get(route('shift-assignments.index'))->assertOk();
        $this->get(route('shift-assignments.create'))->assertOk();

        $this->post(route('shift-assignments.store'), $this->payload($employee, $template, $site))
            ->assertRedirect();
        $assignment = ShiftAssignment::query()->firstOrFail();

        $this->get(route('shift-assignments.index', ['week' => $this->date()]))
            ->assertOk()->assertSeeText('Demo Engineer');
        $this->get(route('shift-assignments.edit', $assignment))->assertOk();
        $this->get(route('dashboard.hr'))->assertOk()->assertSeeText('Calendar')->assertSee('data-calendar-day', false);

        $this->actingAs(User::factory()->create(['role' => 'executive', 'is_active' => true]));
        $this->get(route('shift-templates.index'))->assertOk();
        $this->get(route('shift-assignments.index'))->assertOk();
        $this->get(route('shift-assignments.create'))->assertForbidden();
        $this->post(route('shift-assignments.cancel', $assignment))->assertForbidden();

        foreach (['team_lead', 'employee'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => true]));
            $this->get(route('shift-assignments.index'))->assertForbidden();
            $this->get(route('shift-templates.index'))->assertForbidden();
            $this->post(route('shift-assignments.store'), $this->payload($employee, $template, $site))
                ->assertForbidden();
        }
    }
    public function test_legacy_assignment_edit_and_cancel_cannot_bypass_attendance_lock(): void
    {
        [$employee, $team] = $this->person('ms');
        $template = $this->shift();
        $site = $this->site();
        $this->actingAs($this->hr());
        $payload = $this->payload($employee, $template, $site);
        $this->post(route('shift-assignments.store'), $payload)->assertRedirect();
        $assignment = ShiftAssignment::query()->sole();

        AttendanceSession::query()->create([
            'employee_id' => $employee->id,
            'shift_assignment_id' => $assignment->id,
            'team_id' => $team->id,
            'policy_type' => 'ms',
            'work_date' => $this->date(),
            'timezone' => 'Asia/Jakarta',
            'status' => 'open',
            'clock_in_at_utc' => now('UTC'),
        ]);

        $this->patch(route('shift-assignments.update', $assignment), $payload)
            ->assertSessionHasErrors('work_date');
        $this->post(route('shift-assignments.cancel', $assignment))
            ->assertSessionHasErrors('work_date');
        $this->assertSame(ShiftAssignment::SCHEDULED, $assignment->fresh()->status);
        $this->assertDatabaseCount('shift_assignments', 1);
    }

}
