<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompactUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_attendance_shows_compact_identity_instead_of_verbose_hero(): void
    {
        $user = User::factory()->create([
            'name' => 'Pilot User', 'email' => 'pilot@example.invalid',
            'role' => 'employee', 'is_active' => true,
        ]);
        $department = Department::query()->create([
            'code' => 'OPS', 'name' => 'Operations',
        ]);
        $position = Position::query()->create([
            'department_id' => $department->id, 'name' => 'Engineer',
        ]);
        $employee = Employee::query()->create([
            'employee_number' => 'PILOT01',
            'full_name' => 'Pilot Test User',
            'work_email' => $user->email,
            'position_id' => $position->id, 'is_active' => true,
        ]);
        $employee->user_id = $user->id;
        $employee->save();

        $this->actingAs($user)->get(route('attendance.index'))
            ->assertOk()
            ->assertSeeText('My Attendance')
            ->assertSee('attendance-shell-compact')
            ->assertSee('attendance-identity')
            ->assertSeeText('Pilot Test User')
            ->assertSeeText('Scheduled shifts')
            ->assertSeeText('Recent attendance')
            ->assertSeeText('Attendance & privacy')
            ->assertDontSee('attendance-gradient')
            ->assertDontSee('Clock In and Clock Out using a live selfie');
    }

    public function test_hr_schedule_provides_collapsible_guidance_without_top_explanatory_paragraph(): void
    {
        $hr = User::factory()->create([
            'role' => 'hr_admin', 'is_active' => true,
        ]);
        $this->actingAs($hr)->get(route('roster-planner.index'))
            ->assertOk()
            ->assertSee('hrm-inline-help')
            ->assertSeeText('How to edit')
            ->assertSeeText('Scheduling rules')
            ->assertSee('planner-scroll')
            ->assertDontSee('Click a day to edit. Drag across cells');

        $this->get(route('dashboard.hr'))->assertOk()
            ->assertDontSeeText('Live records from your Metrotech HRM database')
            ->assertSee('class="hero-overline"', false)
            ->assertDontSee('METROTECH / HR MANAGEMENT')
            ->assertDontSee('class="section-date"',false)
            ->assertSeeText('Open full calendar');
    }

    public function test_shared_ui_styles_have_single_line_tables_without_globally_disabling_scroll(): void
    {
        $css = file_get_contents(public_path('assets/hrm.css'));
        $this->assertStringContainsString('overflow-x:auto', $css);
        $this->assertStringContainsString('.hrm-app .management-table td', $css);
        $this->assertStringContainsString('white-space:nowrap;word-break:normal;overflow-wrap:normal;', $css);
        $this->assertStringContainsString('.hrm-app .roster-planner-filter', $css);
        $this->assertStringContainsString('.hrm-app .attendance-identity', $css);
        $this->assertStringContainsString('.hrm-inline-help summary', $css);
        $this->assertStringNotContainsString('body.hrm-app {overflow:hidden', $css);
    }

    public function test_admin_add_edit_forms_have_a_shared_modal_shell_and_keep_native_form_routes(): void
    {
        $hr = User::factory()->create(['role' => 'hr_admin', 'is_active' => true]);
        $this->actingAs($hr)->get(route('departments.index'))
            ->assertOk()->assertSee('id="metrotech-edit-dialog"', false)
            ->assertSee('assets/edit-dialog.js?v=2');

        foreach (['departments','divisions','positions','worksites','employees','teams','shift-templates','shift-assignments'] as $resource) {
            $response = $this->get(route($resource.'.create',['modal'=>1]));
            $response->assertOk()->assertSee('embedded-form-view')
                ->assertDontSee('id="metrotech-edit-dialog"',false)
                ->assertSee('method="POST"',false);
        }
        $this->assertStringContainsString('grid-template-rows:12px 32px', file_get_contents(public_path('assets/compact.css')));
        $this->assertStringContainsString('height:auto',file_get_contents(public_path('assets/edit-dialog.css')));
        $this->assertStringContainsString('ResizeObserver',file_get_contents(public_path('assets/edit-dialog.js')));
    }

    public function test_date_picker_is_shared_across_dashboard_leave_and_embedded_forms(): void
    {
        $hr = User::factory()->create(['role' => 'hr_admin', 'is_active' => true]);
        $this->actingAs($hr);
        foreach ([
            route('dashboard.hr', ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-09']),
            route('leave.index'),
            route('shift-assignments.create', ['modal' => 1]),
        ] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('assets/metrotech-date.js?v=1')
                ->assertSee('assets/metrotech-date.css?v=1')
                ->assertSee('type="date"', false);
        }
        $this->assertStringNotContainsString('mt-leave-calendar', file_get_contents(public_path('assets/leave.js')));
        $this->assertStringContainsString('input[type="date"]', file_get_contents(public_path('assets/metrotech-date.js')));
    }

    public function test_mobile_navigation_keeps_semantic_summary_and_table_region_is_keyboard_accessible(): void
    {
        $hr = User::factory()->create([
            'role' => 'hr_admin', 'is_active' => true,
        ]);
        $this->actingAs($hr)->get(route('employees.index'))
            ->assertOk()
            ->assertSee('class="mobile-menu"', false)
            ->assertSeeText('Menu')
            ->assertSee('tabindex="0" role="region" aria-label="Scrollable table"', false)
            ->assertSee('assets/hrm.css?v=14');
    }
}


