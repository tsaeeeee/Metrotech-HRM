<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\MasterAuditLog;
use App\Models\Position;
use App\Models\ShiftAssignment;
use App\Models\ShiftTemplate;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardUiV2Test extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create([
            'role' => $role, 'is_active' => true, 'name' => 'Test Administrator',
        ]);
    }

    public function test_hr_dashboard_renders_gradient_snapshot_and_real_counts_without_audit_pii(): void
    {
        $hr = $this->user('hr_admin');
        $department = Department::query()->create(['code' => 'OPS', 'name' => 'Operations']);
        $position = Position::query()->create([
            'department_id' => $department->id, 'name' => 'Engineer',
        ]);
        Employee::query()->create([
            'employee_number' => 'MT0001',
            'full_name' => 'Demo Engineer',
            'work_email' => 'demo@example.invalid',
            'position_id' => $position->id,
        ]);
        MasterAuditLog::query()->create([
            'actor_id' => $hr->id, 'entity' => 'employees', 'record_id' => 1,
            'action' => 'created',
            'details' => ['after' => ['work_email' => 'private-worker@example.invalid']],
        ]);

        $this->actingAs($hr)
            ->get(route('dashboard.hr'))
            ->assertOk()
            ->assertSee('hero-card')
            ->assertSeeText('Total Employees')
            ->assertSeeText('Attendance Report')
            ->assertSeeText('Calendar')
            ->assertSeeText('Attendance Report')
            ->assertDontSeeText('Add Employee')
            ->assertDontSee('workspace-panel')
            ->assertSeeText('Shift Roster')
            ->assertSeeText('1 Employees')
            ->assertDontSee('private-worker@example.invalid')
            ->assertSee('assets/hrm.css')
            ->assertSee('Search employees...');
    }

    public function test_executive_dashboard_remains_read_only(): void
    {
        $this->actingAs($this->user('executive'))
            ->get(route('dashboard.executive'))
            ->assertOk()
            ->assertSee('hero-card')
            ->assertSeeText('Executive Dashboard')
            ->assertSeeText('Calendar')
            ->assertDontSee('Add Employee')
            ->assertDontSee('Assign Shift');
    }

    public function test_team_lead_and_employee_see_only_scoped_navigation_and_no_fictitious_stats(): void
    {
        foreach (['team_lead', 'employee'] as $role) {
            $this->actingAs($this->user($role));
            $this->get(route('dashboard'))
                ->assertRedirect();

            $response = $this->get(route($role === 'team_lead' ? 'dashboard.team' : 'dashboard.employee'));
            $response->assertOk()
                ->assertSee('hero-card')
                ->assertDontSee('Search employees...')
                ->assertDontSee('route("employees.index")')
                ->assertDontSee('Total Employees')
                ->assertDontSee('Add Employee')
                ->assertDontSeeText('In development')
                ->assertSeeText($role === 'team_lead' ? 'Team Operations' : 'Clock In & Clock Out');

            auth()->logout();
        }
    }

    public function test_upcoming_shift_panel_renders_real_current_schedule(): void
    {
        $hr = $this->user('hr_admin');
        $dept = Department::query()->create(['code' => 'OPS', 'name' => 'Operations']);
        $pos = Position::query()->create(['department_id' => $dept->id, 'name' => 'Engineer']);
        $team = Team::query()->create(['code' => 'MS', 'name' => 'Managed Services', 'policy_type' => 'ms']);
        $employee = Employee::query()->create([
            'employee_number' => 'MTHRM-1', 'full_name' => 'Test Shift Worker',
            'work_email' => 'worker@example.invalid', 'position_id' => $pos->id,
        ]);
        $template = ShiftTemplate::query()->create([
            'code' => 'DAY', 'name' => 'Morning Shift',
            'start_time' => '09:00', 'end_time' => '17:00', 'duration_minutes' => 480,
        ]);
        $workDate = CarbonImmutable::today('Asia/Jakarta');
        ShiftAssignment::query()->create([
            'employee_id' => $employee->id, 'team_id' => $team->id,
            'shift_template_id' => $template->id, 'work_date' => $workDate->toDateString(),
            'timezone' => 'Asia/Jakarta', 'policy_type' => 'ms',
            'starts_at_utc' => $workDate->setTime(9, 0)->utc()->format('Y-m-d H:i:s'),
            'ends_at_utc' => $workDate->setTime(17, 0)->utc()->format('Y-m-d H:i:s'),
            'status' => 'scheduled',
        ]);

        $this->actingAs($hr)->get(route('dashboard.hr'))->assertOk()
            ->assertSeeText('Attendance Report')
            ->assertDontSeeText('Report details')
            ->assertSeeText('1 Shifts Today');
    }
}

