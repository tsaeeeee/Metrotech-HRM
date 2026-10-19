<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\Department;
use App\Models\Employee;
use App\Models\MasterAuditLog;
use App\Models\Position;
use App\Models\RosterDayMark;
use App\Models\ShiftAssignment;
use App\Models\ShiftTemplate;
use App\Models\Team;
use App\Models\User;
use App\Models\Worksite;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RosterPlannerTest extends TestCase
{
    use RefreshDatabase;

    private function setupTeam(string $policy = 'ms'): array
    {
        $department = Department::query()->create(['code' => 'OPS', 'name' => 'Operations']);
        $position = Position::query()->create(['department_id' => $department->id, 'name' => 'Engineer']);
        $team = Team::query()->create(['code' => 'TEAM1', 'name' => 'EdgeDC 24/7', 'policy_type' => $policy]);
        $employee = Employee::query()->create([
            'employee_number' => 'MT01', 'full_name' => 'Test Engineer',
            'work_email' => 'test@example.invalid', 'position_id' => $position->id,
        ]);
        $employee->memberships()->create(['team_id' => $team->id, 'started_at' => now()->subDay()]);
        $template = ShiftTemplate::query()->create([
            'code' => 'A1', 'name' => 'Morning', 'start_time' => '08:00',
            'end_time' => '16:00', 'duration_minutes' => 480,
        ]);
        $other = ShiftTemplate::query()->create([
            'code' => 'B1', 'name' => 'Afternoon', 'start_time' => '16:00',
            'end_time' => '00:00', 'duration_minutes' => 480,
        ]);
        $site = Worksite::query()->create([
            'code' => 'DC01', 'name' => 'EdgeDC', 'latitude' => -6.2,
            'longitude' => 106.8, 'geofence_radius_m' => 150,
            'max_accuracy_m' => 100, 'timezone' => 'Asia/Jakarta',
        ]);
        $month = CarbonImmutable::today('Asia/Jakarta')->addMonthNoOverflow()->startOfMonth();

        return [$team, $employee, $template, $other, $site, $month];
    }

    private function payload(Team $team, Employee $employee, CarbonImmutable $date, string $code, ?Worksite $site): array
    {
        return [
            'employee_id' => $employee->id, 'team' => $team->id,
            'month' => $date->format('Y-m'), 'work_date' => $date->toDateString(),
            'code' => $code, 'worksite_id' => $site?->id,
        ];
    }

    public function test_hr_can_open_monthly_matrix_and_assign_shift_from_cell(): void
    {
        [$team, $employee, $template, $other, $site, $month] = $this->setupTeam();
        $this->actingAs(User::factory()->create(['role' => 'hr_admin', 'is_active' => true]));

        $this->get(route('roster-planner.index', ['month' => $month->format('Y-m'), 'team' => $team->id]))
            ->assertOk()->assertSeeText('Monthly Roster Planner')
            ->assertSee('data-roster-cell')
            ->assertSeeText('Fill range')
            ->assertSeeText('OFF')
            ->assertSeeText('ONCALL');

        $this->post(route('roster-planner.save'), $this->payload($team, $employee, $month, 'SHIFT_'.$template->id, $site))
            ->assertRedirect(route('roster-planner.index', ['month' => $month->format('Y-m'), 'team' => $team->id]));

        $assignment = ShiftAssignment::query()->sole();
        $this->assertSame('scheduled', $assignment->status);
        $this->assertSame('A1', $assignment->shiftTemplate->code);
        $this->assertSame($site->id, $assignment->worksite_id);
        $this->assertSame(480, (int) round(($assignment->ends_at_utc->getTimestamp() - $assignment->starts_at_utc->getTimestamp()) / 60));
        $this->assertDatabaseCount('master_audit_logs', 1);

        $this->get(route('roster-planner.index', ['month' => $month->format('Y-m'), 'team' => $team->id]))
            ->assertOk()->assertSeeText('8.0')->assertSee('tone-a1');
    }

    public function test_off_oncall_and_return_to_shift_preserve_cancellation_audit(): void
    {
        [$team, $employee, $template, $other, $site, $month] = $this->setupTeam();
        $this->actingAs(User::factory()->create(['role' => 'hr_admin', 'is_active' => true]));
        $base = $this->payload($team, $employee, $month, 'SHIFT_'.$template->id, $site);
        $this->post(route('roster-planner.save'), $base)->assertRedirect();

        $this->post(route('roster-planner.save'), [...$base, 'code' => 'OFF'])->assertRedirect();
        $this->assertSame('cancelled', ShiftAssignment::query()->sole()->status);
        $this->assertSame('off', RosterDayMark::query()->sole()->mark);

        $this->post(route('roster-planner.save'), [...$base, 'code' => 'ONCALL'])->assertRedirect();
        $this->assertSame('oncall', RosterDayMark::query()->sole()->mark);
        $this->assertDatabaseCount('shift_assignments', 1);

        $this->post(route('roster-planner.save'), [...$base, 'code' => 'SHIFT_'.$other->id])->assertRedirect();
        $this->assertSame('scheduled', ShiftAssignment::query()->sole()->status);
        $this->assertSame($other->id, ShiftAssignment::query()->sole()->shift_template_id);
        $this->assertDatabaseCount('roster_day_marks', 0);
        $this->assertGreaterThanOrEqual(4, MasterAuditLog::query()->count());
    }

    public function test_bulk_fill_three_days_and_rejects_cross_month_without_partial_update(): void
    {
        [$team, $employee, $template, $other, $site, $month] = $this->setupTeam('mobile');
        $this->actingAs(User::factory()->create(['role' => 'hr_admin', 'is_active' => true]));
        $payload = $this->payload($team, $employee, $month, 'SHIFT_'.$template->id, null);
        unset($payload['work_date']);
        $payload['date_from'] = $month->toDateString();
        $payload['date_to'] = $month->addDays(2)->toDateString();

        $this->post(route('roster-planner.range'), $payload)->assertRedirect();
        $this->assertDatabaseCount('shift_assignments', 3);

        $this->post(route('roster-planner.range'), [
            ...$payload, 'date_to' => $month->addMonth()->toDateString(),
        ])->assertSessionHasErrors('date_to');
        $this->assertDatabaseCount('shift_assignments', 3);
    }

    public function test_attendance_evidence_blocks_edits_and_bulk_rolls_back(): void
    {
        [$team, $employee, $template, $other, $site, $month] = $this->setupTeam();
        $this->actingAs(User::factory()->create(['role' => 'hr_admin', 'is_active' => true]));

        $second = $month->addDay();
        $base = $this->payload($team, $employee, $second, 'SHIFT_'.$template->id, $site);
        $this->post(route('roster-planner.save'), $base)->assertRedirect();
        $assignment = ShiftAssignment::query()->sole();
        AttendanceSession::query()->create([
            'employee_id' => $employee->id,
            'shift_assignment_id' => $assignment->id,
            'team_id' => $team->id, 'policy_type' => 'ms',
            'work_date' => $second->toDateString(), 'timezone' => 'Asia/Jakarta',
            'status' => 'open', 'clock_in_at_utc' => now('UTC'),
        ]);

        $this->post(route('roster-planner.save'), [...$base, 'code' => 'OFF'])
            ->assertSessionHasErrors('work_date');
        $this->assertSame('scheduled', $assignment->fresh()->status);

        $bulk = $this->payload($team, $employee, $month, 'ONCALL', $site);
        unset($bulk['work_date']);
        $bulk['date_from'] = $month->toDateString();
        $bulk['date_to'] = $month->addDays(2)->toDateString();
        $this->post(route('roster-planner.range'), $bulk)->assertSessionHasErrors('work_date');

        // Day 1 must also have been rolled back.
        $this->assertDatabaseCount('roster_day_marks', 0);
        $this->assertSame('scheduled', $assignment->fresh()->status);
    }

    public function test_permissions_and_mobile_worksite_policy_are_preserved(): void
    {
        [$team, $employee, $template, $other, $site, $month] = $this->setupTeam('mobile');
        $payload = $this->payload($team, $employee, $month, 'SHIFT_'.$template->id, $site);

        $this->actingAs(User::factory()->create(['role' => 'employee', 'is_active' => true]));
        $this->get(route('roster-planner.index'))->assertForbidden();
        $this->post(route('roster-planner.save'), $payload)->assertForbidden();
        $this->assertDatabaseCount('shift_assignments', 0);

        $this->actingAs(User::factory()->create(['role' => 'executive', 'is_active' => true]));
        $this->get(route('roster-planner.index', ['month' => $month->format('Y-m'), 'team' => $team->id]))
            ->assertOk()->assertDontSee('data-roster-cell');
        $this->post(route('roster-planner.range'), $payload)->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'hr_admin', 'is_active' => true]));
        $this->post(route('roster-planner.save'), $payload)->assertRedirect();
        $this->assertNull(ShiftAssignment::query()->sole()->worksite_id);
    }

    public function test_cannot_edit_past_dates_or_another_team_member(): void
    {
        [$team, $employee, $template, $other, $site, $month] = $this->setupTeam();
        $this->actingAs(User::factory()->create(['role' => 'hr_admin', 'is_active' => true]));
        $yesterday = CarbonImmutable::today('Asia/Jakarta')->subDay();
        $this->post(route('roster-planner.save'), $this->payload($team, $employee, $yesterday, 'SHIFT_'.$template->id, $site))
            ->assertSessionHasErrors('work_date');

        $different = Team::query()->create(['code' => 'OTHER', 'name' => 'Other', 'policy_type' => 'ms']);
        $this->post(route('roster-planner.save'), [
            ...$this->payload($team, $employee, $month, 'SHIFT_'.$template->id, $site),
            'team' => $different->id,
        ])->assertSessionHasErrors('employee_id');
        $this->assertDatabaseCount('shift_assignments', 0);
    }
}
