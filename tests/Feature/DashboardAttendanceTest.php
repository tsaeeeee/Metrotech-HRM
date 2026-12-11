<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\DashboardNote;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\ShiftAssignment;
use App\Models\ShiftTemplate;
use App\Models\Team;
use App\Models\User;
use App\Support\AttendanceDashboard;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function shift(string $name, string $workDate, int $number = 1): array
    {
        $department = Department::query()->firstOrCreate(['code' => 'OPS'], ['name' => 'Ops']);
        $position = Position::query()->firstOrCreate([
            'department_id' => $department->id,'name' => 'Engineer',
        ]);
        $team = Team::query()->firstOrCreate(
            ['code' => $name],['name' => $name, 'policy_type' => 'mobile','is_active' => true]
        );
        $employee = Employee::query()->create([
            'employee_number' => 'W'.str_pad($number, 3, '0', STR_PAD_LEFT),
            'full_name' => 'Worker '.$number,
            'work_email' => 'worker'.$number.'@example.invalid',
            'position_id' => $position->id,
        ]);
        $template = ShiftTemplate::query()->firstOrCreate(
            ['code' => 'DAY'],[
                'name' => 'Day Shift','start_time' => '08:00',
                'end_time' => '16:00','duration_minutes' => 480,
            ]
        );
        $start = CarbonImmutable::parse($workDate.' 08:00:00','Asia/Jakarta')->utc();
        $end = CarbonImmutable::parse($workDate.' 16:00:00','Asia/Jakarta')->utc();
        $shift = ShiftAssignment::query()->create([
            'employee_id' => $employee->id,'team_id' => $team->id,
            'shift_template_id' => $template->id,'work_date' => $workDate,
            'timezone' => 'Asia/Jakarta','policy_type' => 'mobile',
            'starts_at_utc' => $start,'ends_at_utc' => $end,'status' => 'scheduled',
        ]);
        return [$shift,$employee,$team];
    }

    public function test_team_chart_counts_only_real_assignments_and_recognizes_missing_vs_upcoming(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-21 18:00:00','Asia/Jakarta'));
        [$completed,$employeeA] = $this->shift('Managed Services','2026-10-21',1);
        [$missing] = $this->shift('Managed Services','2026-10-21',2);
        [$future] = $this->shift('Mobile','2026-10-22',3);

        AttendanceSession::query()->create([
            'employee_id' => $employeeA->id,
            'shift_assignment_id' => $completed->id,
            'team_id' => $completed->team_id, 'policy_type' => 'mobile',
            'work_date' => '2026-10-21','timezone' => 'Asia/Jakarta',
            'clock_in_at_utc' => CarbonImmutable::parse('2026-10-21 08:00','Asia/Jakarta')->utc(),
            'clock_out_at_utc' => CarbonImmutable::parse('2026-10-21 16:00','Asia/Jakarta')->utc(),
            'elapsed_minutes' => 480, 'status' => AttendanceSession::VALID,
        ]);

        $today = CarbonImmutable::today('Asia/Jakarta');
        $result = app(AttendanceDashboard::class)->forPeriod('today', $today, $today->startOfMonth());
        $ms = collect($result['chartRows'])->firstWhere('name','Managed Services');
        $this->assertSame(1,$ms['completed']);
        $this->assertSame(1,$ms['missing']);
        $this->assertSame(0,$ms['awaiting']);

        $result = app(AttendanceDashboard::class)->forPeriod('month', $today, $today->startOfMonth());
        $mobile = collect($result['chartRows'])->firstWhere('name','Mobile');
        $this->assertSame(1,$mobile['awaiting']);
        $this->assertSame(2,$result['calendarDaily']['2026-10-21']['scheduled']);
        $this->assertSame(1,$result['calendarDaily']['2026-10-21']['issues']);

        $this->actingAs($this->user('hr_admin'))->get(route('dashboard.hr', ['range' => 'today']))
            ->assertOk()->assertSeeText('Attendance Report')
            ->assertDontSeeText('Report details')->assertSeeText('Attendance records')
            ->assertSeeText('Calendar')->assertSee('attendance-trend-svg');

        $this->travelBack();
    }

    public function test_daily_trend_aggregates_teams_preserves_empty_days_and_excludes_cancelled_shifts(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-21 18:00:00', 'Asia/Jakarta'));
        foreach (['MS', 'Mobile'] as $index => $team) {
            [$shift, $employee] = $this->shift($team, '2026-10-19', $index + 1);
            // Overnight completion belongs to the roster's work_date, not checkout date.
            $shift->update([
                'starts_at_utc' => CarbonImmutable::parse('2026-10-19 22:00', 'Asia/Jakarta')->utc(),
                'ends_at_utc' => CarbonImmutable::parse('2026-10-20 06:00', 'Asia/Jakarta')->utc(),
            ]);
            AttendanceSession::query()->create([
                'employee_id' => $employee->id, 'shift_assignment_id' => $shift->id,
                'team_id' => $shift->team_id, 'policy_type' => 'mobile',
                'work_date' => '2026-10-19', 'timezone' => 'Asia/Jakarta',
                'clock_in_at_utc' => $shift->starts_at_utc,
                'clock_out_at_utc' => $shift->ends_at_utc,
                'elapsed_minutes' => 480, 'status' => AttendanceSession::VALID,
            ]);
        }
        [$cancelled] = $this->shift('Mobile', '2026-10-19', 3);
        $cancelled->update(['status' => 'cancelled']);
        $this->shift('Mobile', '2026-10-22', 4);
        $today = CarbonImmutable::today('Asia/Jakarta');
        $stats = app(AttendanceDashboard::class);
        $week = collect($stats->forPeriod('week', $today, $today->startOfMonth())['attendanceTrend'])->keyBy('date');
        $this->assertCount(7, $week);
        $this->assertSame(2, $week['2026-10-19']['completed']);
        $this->assertSame(2, $week['2026-10-19']['scheduled']);
        $this->assertSame(0, $week['2026-10-20']['completed']);
        $this->assertFalse($week->has('2026-10-22'));
        $month = collect($stats->forPeriod('month', $today, $today->startOfMonth())['attendanceTrend'])->keyBy('date');
        $this->assertCount(31, $month);
        $this->assertNull($month['2026-10-22']['completed']);
        $this->assertSame(1, $month['2026-10-22']['awaiting']);
        $this->assertSame(0, $month['2026-10-22']['missing']);
        $this->travelBack();
    }

    public function test_empty_single_day_and_future_reports_render_without_invented_completions(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-21 18:00:00', 'Asia/Jakarta'));
        $this->actingAs($this->user('hr_admin'));
        $today = CarbonImmutable::today('Asia/Jakarta');
        $series = app(AttendanceDashboard::class)->forPeriod('today', $today, $today->startOfMonth())['attendanceTrend'];
        $this->assertCount(1, $series);
        $this->assertSame(0, $series[0]['completed']);
        $this->get(route('dashboard.hr', ['range' => 'today']))
            ->assertOk()->assertSeeText('No scheduled shifts in this period.')
            ->assertSee('data-trend-point', false);
        $this->shift('Mobile', '2026-11-10', 1);
        $this->get(route('dashboard.hr', ['range' => 'month', 'month' => '2026-11']))
            ->assertOk()->assertSeeText('Future period — no attendance recorded yet.')
            ->assertDontSee('data-trend-point', false);
        $this->travelBack();
    }

    public function test_long_attendance_range_fits_one_svg_and_keeps_every_daily_point(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 18:00:00', 'Asia/Jakarta'));
        $this->actingAs($this->user('hr_admin'));
        $response = $this->get(route('dashboard.hr', [
            'range' => 'custom', 'from' => '2026-01-01', 'to' => '2026-12-31',
        ]))->assertOk()
            ->assertSee('viewBox="0 0 850 230"', false)
            ->assertDontSee('bar-chart-scroll', false)
            ->assertSee('assets/compact.css?v=9')
            ->assertSee('assets/calendar.css?v=2');
        $html = $response->getContent();
        $this->assertSame(365, substr_count($html, 'data-trend-point '));
        $this->assertSame(7, substr_count($html, 'class="trend-axis trend-date-axis"'));
        $this->assertStringContainsString('data-label="01 Jan"', $html);
        $this->assertStringContainsString('data-label="31 Dec"', $html);
        $this->assertStringNotContainsString('style="min-width:', $html);
        $this->travelBack();
    }

    public function test_hr_notes_create_edit_clear_and_audit_without_storing_free_text_in_audit(): void
    {
        $hr = $this->user('hr_admin');
        $this->actingAs($hr);
        $date = '2026-11-17';
        $this->post(route('dashboard.notes.save'), [
            'note_date' => $date,'content' => 'Timesheet approval cutoff',
            'range' => 'month',
        ])->assertRedirect(route('dashboard.hr',[
            'month' => '2026-11','day' => $date,'range' => 'month',
        ]));
        $this->assertDatabaseHas('dashboard_notes',[
            'note_date' => $date,'content' => 'Timesheet approval cutoff','updated_by' => $hr->id,
        ]);
        $this->get(route('dashboard.hr',['month'=>'2026-11','day'=>$date]))
            ->assertOk()->assertDontSeeText('Timesheet approval cutoff')->assertDontSeeText('Office note');
        $this->assertDatabaseHas('master_audit_logs',[
            'entity' => 'dashboard_notes','action' => 'created','actor_id' => $hr->id,
        ]);
        $this->assertDatabaseMissing('master_audit_logs',[
            'details' => 'Timesheet approval cutoff',
        ]);

        $this->post(route('dashboard.notes.save'),[
            'note_date' => $date, 'content' => 'Review updated',
        ])->assertRedirect();
        $this->assertSame('Review updated', DashboardNote::query()->sole()->content);

        $this->post(route('dashboard.notes.save'),[
            'note_date' => $date,'content' => ' ',
        ])->assertRedirect();
        $this->assertDatabaseCount('dashboard_notes',0);
        $this->assertDatabaseHas('master_audit_logs',[
            'entity' => 'dashboard_notes','action' => 'deleted',
        ]);
    }

    public function test_legacy_office_notes_are_hidden_and_write_permissions_remain_restricted(): void
    {
        DashboardNote::query()->create([
            'note_date' => '2026-11-17','content' => 'Executive read-only note',
        ]);
        $this->actingAs($this->user('executive'))
            ->get(route('dashboard.executive',['month'=>'2026-11','day'=>'2026-11-17']))
            ->assertOk()->assertDontSeeText('Executive read-only note')
            ->assertDontSee('ops-note-form');
        $this->post(route('dashboard.notes.save'),[
            'note_date' => '2026-11-17','content'=>'Should be denied',
        ])->assertForbidden();
        $this->actingAs($this->user('employee'))->get(route('dashboard.hr'))
            ->assertForbidden();
        $this->post(route('dashboard.notes.save'),[
            'note_date' => '2026-11-17','content'=>'Denied',
        ])->assertForbidden();
        $this->assertSame('Executive read-only note',DashboardNote::query()->sole()->content);
    }

    public function test_note_validation_rejects_invalid_date_or_overlong_content(): void
    {
        $this->actingAs($this->user('hr_admin'))
            ->post(route('dashboard.notes.save'),[
                'note_date' => '2026-13-48','content' => 'bad',
            ])->assertSessionHasErrors('note_date');
        $this->post(route('dashboard.notes.save'),[
            'note_date' => '2026-11-17','content' => str_repeat('A',201),
        ])->assertSessionHasErrors('content');
        $this->assertDatabaseCount('dashboard_notes',0);
    }

    public function test_dropdown_progressively_enhances_native_controls_without_changing_form_names(): void
    {
        $hr = $this->user('hr_admin');
        $this->actingAs($hr)->get(route('roster-planner.index'))->assertOk()
            ->assertSee('name="team"',false)
            ->assertSee('metrotech-select.js?v=3');
        $js=file_get_contents(public_path('assets/metrotech-select.js'));
        $this->assertStringContainsString('select.dispatchEvent', $js);
        $this->assertStringContainsString("event.key === 'Escape'", $js);
        $this->assertStringContainsString("event.key === 'ArrowDown'", $js);
        $this->assertStringContainsString('role', $js);
    }
}

