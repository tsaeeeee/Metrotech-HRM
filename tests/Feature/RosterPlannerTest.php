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
            ->assertOk()->assertSeeText('Schedule Details')
            ->assertSee('data-roster-cell')
            ->assertSeeText('Multi-select')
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
    public function test_calendar_multi_cell_saves_exact_selected_dates_and_employees_only(): void
    {
        [$team, $employee, $a1, $b1, $site, $month] = $this->setupTeam('ms');
        $second = Employee::query()->create([
            'employee_number' => 'MT02', 'full_name' => 'Second Worker',
            'work_email' => 'second@example.invalid', 'position_id' => $employee->position_id,
        ]);
        $second->memberships()->create(['team_id' => $team->id, 'started_at' => now()->subDay()]);
        $this->actingAs(User::factory()->create(['role' => 'hr_admin', 'is_active' => true]));

        $firstDay = $month->toDateString();
        $nextDay = $month->addDay()->toDateString();
        $thirdDay = $month->addDays(2)->toDateString();
        $cells = [
            ['employee_id' => $employee->id, 'work_date' => $firstDay],
            ['employee_id' => $employee->id, 'work_date' => $nextDay],
            ['employee_id' => $second->id, 'work_date' => $thirdDay],
        ];

        $this->get(route('roster-planner.index', [
            'team' => $team->id, 'month' => $month->format('Y-m'),
        ]))->assertOk()
            ->assertSee('planner-edit-selection')
            ->assertSee('data-row=')
            ->assertSee('data-col=')
            ->assertDontSee('data-bulk-fill')
            ->assertSee('Schedule Details');

        $this->post(route('roster-planner.cells'), [
            'team' => $team->id, 'month' => $month->format('Y-m'),
            'code' => 'SHIFT_'.$a1->id, 'worksite_id' => $site->id,
            'cells' => $cells,
        ])->assertRedirect();

        $this->assertDatabaseCount('shift_assignments', 3);
        $this->assertDatabaseHas('shift_assignments', [
            'employee_id' => $second->id, 'work_date' => $thirdDay,
            'shift_template_id' => $a1->id,
        ]);
        $this->assertDatabaseMissing('shift_assignments', [
            'employee_id' => $second->id, 'work_date' => $firstDay,
        ]);

        $this->post(route('roster-planner.cells'), [
            'team' => $team->id, 'month' => $month->format('Y-m'),
            'code' => 'SHIFT_'.$b1->id, 'worksite_id' => $site->id,
            'cells' => [$cells[1]],
        ])->assertRedirect();

        $this->assertDatabaseCount('shift_assignments', 3);
        $this->assertDatabaseHas('shift_assignments', [
            'employee_id' => $employee->id, 'work_date' => $nextDay,
            'shift_template_id' => $b1->id,
        ]);

        $this->post(route('roster-planner.cells'), [
            'team' => $team->id, 'month' => $month->format('Y-m'),
            'code' => 'CLEAR', 'cells' => [$cells[0], $cells[2]],
        ])->assertRedirect();
        $this->assertEquals(1, ShiftAssignment::query()
            ->where('status', ShiftAssignment::SCHEDULED)->count());
        $this->assertDatabaseCount('shift_assignments', 3); // cancelled, not deleted
    }

    public function test_multi_cell_edit_is_atomic_when_one_cell_has_attendance(): void
    {
        [$team, $employee, $a1, $b1, $site, $month] = $this->setupTeam('ms');
        $this->actingAs(User::factory()->create(['role' => 'hr_admin', 'is_active' => true]));
        $blockedDate = $month->addDay();
        $this->post(route('roster-planner.save'), $this->payload(
            $team, $employee, $blockedDate, 'SHIFT_'.$a1->id, $site
        ))->assertRedirect();
        $assignment = ShiftAssignment::query()->sole();
        AttendanceSession::query()->create([
            'employee_id' => $employee->id, 'shift_assignment_id' => $assignment->id,
            'team_id' => $team->id, 'policy_type' => 'ms',
            'work_date' => $blockedDate->toDateString(), 'timezone' => 'Asia/Jakarta',
            'status' => 'open', 'clock_in_at_utc' => now('UTC'),
        ]);

        $this->post(route('roster-planner.cells'), [
            'team' => $team->id, 'month' => $month->format('Y-m'),
            'code' => 'OFF', 'cells' => [
                ['employee_id' => $employee->id, 'work_date' => $month->toDateString()],
                ['employee_id' => $employee->id, 'work_date' => $blockedDate->toDateString()],
            ],
        ])->assertSessionHasErrors('work_date');

        $this->assertDatabaseCount('roster_day_marks', 0);
        $this->assertSame('scheduled', $assignment->fresh()->status);
    }

    public function test_multi_cell_validation_rejects_out_of_month_duplicates_and_cross_team(): void
    {
        [$team, $employee, $a1, $b1, $site, $month] = $this->setupTeam('ms');
        $this->actingAs(User::factory()->create(['role' => 'hr_admin', 'is_active' => true]));
        $cell = ['employee_id' => $employee->id, 'work_date' => $month->toDateString()];
        $base = ['team' => $team->id, 'month' => $month->format('Y-m'), 'code' => 'OFF'];

        $this->post(route('roster-planner.cells'), [...$base, 'cells' => [$cell, $cell]])
            ->assertSessionHasErrors('cells');

        $this->post(route('roster-planner.cells'), [
            ...$base, 'cells' => [[...$cell, 'work_date' => $month->addMonthNoOverflow()->toDateString()]],
        ])->assertSessionHasErrors('cells');

        $other = Team::query()->create([
            'code' => 'OTHER', 'name' => 'Other', 'policy_type' => 'ms',
        ]);
        $this->post(route('roster-planner.cells'), [
            ...$base, 'team' => $other->id, 'cells' => [$cell],
        ])->assertSessionHasErrors('employee_id');
        $this->assertDatabaseCount('roster_day_marks', 0);
    }

    public function test_multi_cell_write_denied_for_executive_and_employee(): void
    {
        [$team, $employee, $template, $other, $site, $month] = $this->setupTeam('mobile');
        $payload = [
            'team' => $team->id, 'month' => $month->format('Y-m'),
            'code' => 'OFF', 'cells' => [[
                'employee_id' => $employee->id,
                'work_date' => $month->toDateString(),
            ]],
        ];
        foreach (['executive', 'employee'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => true]))
                ->post(route('roster-planner.cells'), $payload)->assertForbidden();
        }
        $this->assertDatabaseCount('roster_day_marks', 0);
    }

    private function addMobileWorker(Employee $msEmployee): array
    {
        $team = Team::query()->create(['code' => 'MOBILE', 'name' => 'Mobile Team', 'policy_type' => 'mobile']);
        $employee = Employee::query()->create([
            'employee_number' => 'MOBILE01', 'full_name' => 'Mobile Worker',
            'work_email' => 'mobile@example.invalid', 'position_id' => $msEmployee->position_id,
        ]);
        $employee->memberships()->create(['team_id' => $team->id, 'started_at' => now()->subDay()]);
        return [$team, $employee];
    }

    public function test_unified_schedule_shows_both_teams_and_saves_each_policy_in_one_selection(): void
    {
        [$ms, $employee, $template, $other, $site, $month] = $this->setupTeam();
        [$mobile, $worker] = $this->addMobileWorker($employee);
        $this->actingAs(User::factory()->create(['role' => 'hr_admin', 'is_active' => true]));
        $this->get(route('roster-planner.index', ['month' => $month->format('Y-m')]))
            ->assertOk()->assertSeeText('All teams')->assertSeeText('Test Engineer')->assertSeeText('Mobile Worker');
        $this->get(route('roster-planner.index', ['month' => $month->format('Y-m'), 'team' => $ms->id]))
            ->assertOk()->assertDontSeeText('Mobile Worker');
        $this->post(route('roster-planner.cells'), [
            'month' => $month->format('Y-m'), 'team' => '', 'code' => 'SHIFT_'.$template->id,
            'worksite_id' => $site->id,
            'cells' => [
                ['employee_id' => $employee->id, 'team' => $ms->id, 'work_date' => $month->toDateString()],
                ['employee_id' => $worker->id, 'team' => $mobile->id, 'work_date' => $month->toDateString()],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect(route('roster-planner.index', ['month' => $month->format('Y-m')]));
        $this->assertDatabaseHas('shift_assignments', ['employee_id' => $employee->id, 'policy_type' => 'ms', 'worksite_id' => $site->id]);
        $this->assertDatabaseHas('shift_assignments', ['employee_id' => $worker->id, 'policy_type' => 'mobile', 'worksite_id' => null]);
        $this->assertDatabaseCount('shift_assignments', 2);
    }

    public function test_mixed_selection_rolls_back_when_ms_site_or_mobile_hours_are_invalid(): void
    {
        [$ms, $employee, $template, $other, $site, $month] = $this->setupTeam();
        [$mobile, $worker] = $this->addMobileWorker($employee);
        $this->actingAs(User::factory()->create(['role' => 'hr_admin', 'is_active' => true]));
        $base = ['month' => $month->format('Y-m'), 'code' => 'SHIFT_'.$template->id];
        $msCell = ['employee_id' => $employee->id, 'team' => $ms->id, 'work_date' => $month->toDateString()];
        $mobileCell = ['employee_id' => $worker->id, 'team' => $mobile->id, 'work_date' => $month->toDateString()];
        $this->post(route('roster-planner.cells'), [...$base, 'cells' => [$mobileCell, $msCell]])
            ->assertSessionHasErrors('worksite_id');
        $this->assertDatabaseCount('shift_assignments', 0);
        $this->assertDatabaseCount('master_audit_logs', 0);
        $template->update(['end_time' => '12:00', 'duration_minutes' => 240]);
        $this->post(route('roster-planner.cells'), [...$base, 'worksite_id' => $site->id, 'cells' => [$msCell, $mobileCell]])
            ->assertSessionHasErrors('shift_template_id');
        $this->assertDatabaseCount('shift_assignments', 0);
        $this->assertDatabaseCount('master_audit_logs', 0);
    }

    public function test_unified_selection_rejects_stale_membership_missing_team_and_inactive_team(): void
    {
        [$ms, $employee, $template, $other, $site, $month] = $this->setupTeam();
        [$mobile, $worker] = $this->addMobileWorker($employee);
        $this->actingAs(User::factory()->create(['role' => 'hr_admin', 'is_active' => true]));
        $base = ['month' => $month->format('Y-m'), 'code' => 'OFF'];
        $cell = ['employee_id' => $employee->id, 'work_date' => $month->toDateString()];
        $this->post(route('roster-planner.cells'), [...$base, 'cells' => [$cell]])
            ->assertSessionHasErrors('cells.0.team');
        $this->post(route('roster-planner.cells'), [...$base, 'cells' => [[...$cell, 'team' => $mobile->id]]])
            ->assertSessionHasErrors('employee_id');
        $ms->update(['is_active' => false]);
        $this->post(route('roster-planner.cells'), [...$base, 'cells' => [[...$cell, 'team' => $ms->id]]])
            ->assertSessionHasErrors('employee_id');
        $this->assertDatabaseCount('roster_day_marks', 0);
    }

}
