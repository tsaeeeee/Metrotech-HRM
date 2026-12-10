<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PeopleManagementTest extends TestCase
{
    use RefreshDatabase;

    private function hr(): User
    {
        return User::factory()->create(['role' => 'hr_admin', 'is_active' => true]);
    }

    private function position(): Position
    {
        $department = Department::query()->create([
            'code' => 'OPS', 'name' => 'Operations', 'is_active' => true,
        ]);

        return Position::query()->create([
            'department_id' => $department->id, 'name' => 'Network Engineer', 'is_active' => true,
        ]);
    }

    private function employeeData(int $positionId, ?int $teamId = null): array
    {
        return [
            'employee_number' => 'MT0001',
            'full_name' => 'Test Engineer',
            'work_email' => 'engineer@example.invalid',
            'position_id' => $positionId,
            'team_id' => $teamId,
            'is_active' => '1',
        ];
    }

    public function test_hr_creates_teams_and_employee_with_pending_activation(): void
    {
        $position = $this->position();
        $this->actingAs($this->hr());

        $this->post(route('teams.store'), [
            'code' => 'MS01', 'name' => 'Managed Services', 'policy_type' => 'ms', 'is_active' => '1',
        ])->assertRedirect(route('teams.index'));

        $this->post(route('teams.store'), [
            'code' => 'MOBILE01', 'name' => 'Mobile Engineers', 'policy_type' => 'mobile', 'is_active' => '1',
        ])->assertRedirect(route('teams.index'));

        $ms = Team::query()->where('code', 'MS01')->firstOrFail();
        $mobile = Team::query()->where('code', 'MOBILE01')->firstOrFail();

        $this->post(route('employees.store'), $this->employeeData($position->id, $ms->id))
            ->assertRedirect(route('employees.index'));

        $employee = Employee::query()->firstOrFail();
        $this->assertSame($ms->id, $employee->currentMembership->team_id);
        $this->assertNotNull($employee->user_id);
        $this->assertFalse($employee->user->is_active);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('team_memberships', 1);
        $this->assertDatabaseCount('master_audit_logs', 5);

        $this->patch(route('employees.update', $employee), [
            ...$this->employeeData($position->id, $mobile->id),
            'full_name' => 'Test Engineer Updated',
        ])->assertRedirect(route('employees.index'));

        $employee->refresh();
        $this->assertSame($mobile->id, $employee->currentMembership->team_id);
        $this->assertSame('Test Engineer Updated', $employee->full_name);
        $this->assertDatabaseCount('team_memberships', 2);
        $this->assertDatabaseHas('team_memberships', [
            'employee_id' => $employee->id,
            'team_id' => $ms->id,
        ]);
        $this->assertNotNull(TeamMembership::query()->where('team_id', $ms->id)->value('ended_at'));
        $this->assertNull(TeamMembership::query()->where('team_id', $mobile->id)->value('ended_at'));
        $this->assertSame(1, $employee->memberships()->whereNull('ended_at')->count());

        $this->get(route('employees.index', ['q' => 'Updated', 'team' => $mobile->id]))
            ->assertOk()->assertSeeText('Test Engineer Updated');
    }

    public function test_hr_can_unassign_team_preserving_membership_history(): void
    {
        $position = $this->position();
        $team = Team::query()->create([
            'code' => 'MS01', 'name' => 'Managed Services', 'policy_type' => 'ms',
        ]);
        $employee = Employee::query()->create([
            'employee_number' => 'MT0001',
            'full_name' => 'Demo Person',
            'work_email' => 'demo@example.invalid',
            'position_id' => $position->id,
        ]);
        $employee->memberships()->create(['team_id' => $team->id, 'started_at' => now()]);

        $this->actingAs($this->hr())
            ->patch(route('employees.update', $employee), $this->employeeData($position->id, null))
            ->assertRedirect(route('employees.index'));

        $this->assertNull($employee->fresh()->currentMembership);
        $this->assertSame(1, $employee->memberships()->count());
        $this->assertNotNull($employee->memberships()->first()->ended_at);
    }

    public function test_team_attendance_policy_is_immutable_after_assignment(): void
    {
        $position = $this->position();
        $team = Team::query()->create([
            'code' => 'MS01', 'name' => 'Managed Services', 'policy_type' => 'ms',
        ]);
        $employee = Employee::query()->create([
            'employee_number' => 'MT0001', 'full_name' => 'Demo Person',
            'work_email' => 'demo@example.invalid', 'position_id' => $position->id,
        ]);
        $employee->memberships()->create(['team_id' => $team->id, 'started_at' => now()]);

        $this->actingAs($this->hr())
            ->patch(route('teams.update', $team), [
                'code' => 'MS01', 'name' => 'Managed Services',
                'policy_type' => 'mobile', 'is_active' => '1',
            ])->assertSessionHasErrors('policy_type');

        $this->assertSame('ms', $team->fresh()->policy_type);
    }

    public function test_rejects_inactive_or_nonexistent_position_and_team(): void
    {
        $position = $this->position();
        $team = Team::query()->create([
            'code' => 'OLD', 'name' => 'Inactive Team',
            'policy_type' => 'ms', 'is_active' => false,
        ]);
        $this->actingAs($this->hr());

        $this->post(route('employees.store'), $this->employeeData($position->id, $team->id))
            ->assertSessionHasErrors('team_id');

        $position->update(['is_active' => false]);
        $this->post(route('employees.store'), $this->employeeData($position->id))
            ->assertSessionHasErrors('position_id');

        $this->assertDatabaseCount('employees', 0);
    }

    public function test_rejects_duplicate_employee_number_and_email(): void
    {
        $position = $this->position();
        Employee::query()->create([
            'employee_number' => 'MT0001', 'full_name' => 'Existing Person',
            'work_email' => 'engineer@example.invalid', 'position_id' => $position->id,
        ]);
        $this->actingAs($this->hr());

        $this->post(route('employees.store'), $this->employeeData($position->id))
            ->assertSessionHasErrors(['employee_number', 'work_email']);

        $this->assertDatabaseCount('employees', 1);
    }

    public function test_exec_can_view_employees_and_teams_but_cannot_modify(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'executive', 'is_active' => true]));

        $this->get(route('employees.index'))->assertOk();
        $this->get(route('teams.index'))->assertOk();
        $this->get(route('employees.create'))->assertForbidden();
        $this->post(route('teams.store'), [
            'code' => 'BAD', 'name' => 'Unauthorized', 'policy_type' => 'ms', 'is_active' => '1',
        ])->assertForbidden();

        $this->assertDatabaseCount('teams', 0);
    }

    public function test_employee_and_team_lead_cannot_view_unscoped_employee_registry(): void
    {
        foreach (['employee', 'team_lead'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => true]));

            $this->get(route('employees.index'))->assertForbidden();
            $this->get(route('teams.index'))->assertForbidden();
            $this->post(route('employees.store'), [
                'employee_number' => 'ESCALATE', 'full_name' => 'No',
            ])->assertForbidden();

            auth()->logout();
        }
        $this->assertDatabaseCount('employees', 0);
    }

    public function test_hr_can_open_employee_and_team_forms_without_template_errors(): void
    {
        $position = $this->position();
        $team = Team::query()->create([
            'code' => 'MOBILE', 'name' => 'Mobile Team', 'policy_type' => 'mobile',
        ]);

        $employee = Employee::query()->create([
            'employee_number' => 'MT0009', 'full_name' => 'Demo Engineer',
            'work_email' => 'demo9@example.invalid', 'position_id' => $position->id,
        ]);
        $employee->memberships()->create(['team_id' => $team->id, 'started_at' => now()]);

        $this->actingAs($this->hr());

        $this->get(route('employees.index'))->assertOk()->assertSeeText('Demo Engineer');
        $this->get(route('employees.create'))->assertOk()->assertSeeText('Assigned Team');
        $this->get(route('employees.edit', $employee))->assertOk()->assertSee('Demo Engineer');
        $this->get(route('teams.index'))->assertOk()->assertSeeText('Mobile Team');
        $this->get(route('teams.create'))->assertOk()->assertSeeText('Attendance Policy');
        $this->get(route('teams.edit', $team))->assertOk()->assertSeeText('Mobile Team');
        $this->get(route('dashboard.hr'))->assertOk()->assertSeeText('Employees');
    }

}
