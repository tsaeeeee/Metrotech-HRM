<?php

namespace Tests\Feature;

use App\Domain\Scheduling\ShiftClock;
use App\Models\AttendancePunch;
use App\Models\AttendanceSession;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\ShiftAssignment;
use App\Models\ShiftTemplate;
use App\Models\Team;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $department = Department::query()->create(['code' => 'OPS', 'name' => 'Operations']);
        $position = Position::query()->create([
            'department_id' => $department->id, 'name' => 'Engineer',
        ]);
        $team = Team::query()->create([
            'code' => 'MOBILE', 'name' => 'Mobile Team', 'policy_type' => 'mobile',
        ]);
        $employee = Employee::query()->create([
            'employee_number' => 'MT0001', 'full_name' => 'Test Person',
            'work_email' => 'demo@example.invalid', 'position_id' => $position->id,
        ]);
        $template = ShiftTemplate::query()->create([
            'code' => 'DAY', 'name' => 'Day', 'start_time' => '09:00',
            'end_time' => '17:00', 'duration_minutes' => ShiftClock::minutes('09:00', '17:00'),
        ]);
        $assignment = ShiftAssignment::query()->create([
            'employee_id' => $employee->id, 'team_id' => $team->id,
            'shift_template_id' => $template->id, 'work_date' => '2026-10-20',
            'timezone' => 'Asia/Jakarta', 'policy_type' => 'mobile',
            'starts_at_utc' => '2026-10-20 02:00:00',
            'ends_at_utc' => '2026-10-20 10:00:00',
            'status' => ShiftAssignment::SCHEDULED,
        ]);

        return [$employee, $team, $assignment];
    }

    public function test_an_attendance_session_can_hold_private_in_and_out_punches(): void
    {
        [$employee, $team, $assignment] = $this->fixture();

        $session = AttendanceSession::query()->create([
            'employee_id' => $employee->id, 'shift_assignment_id' => $assignment->id,
            'team_id' => $team->id, 'policy_type' => 'mobile',
            'work_date' => '2026-10-20', 'timezone' => 'Asia/Jakarta',
            'clock_in_at_utc' => '2026-10-20 02:00:00',
            'clock_out_at_utc' => '2026-10-20 10:00:00',
            'elapsed_minutes' => 480, 'status' => AttendanceSession::VALID,
        ]);

        foreach (['in', 'out'] as $type) {
            $session->punches()->create([
                'punch_type' => $type,
                'recorded_at_utc' => $type === 'in' ? '2026-10-20 02:00:00' : '2026-10-20 10:00:00',
                'latitude' => -6.2, 'longitude' => 106.8, 'accuracy_m' => 15,
                'evidence_private_path' => 'attendance/private/test-only.jpg',
                'evidence_sha256' => str_repeat('a', 64),
            ]);
        }

        $this->assertDatabaseCount('attendance_sessions', 1);
        $this->assertDatabaseCount('attendance_punches', 2);
        $this->assertCount(2, $session->punches);
        $this->assertNull($session->punches->first()->toArray()['evidence_private_path'] ?? null);
    }

    public function test_one_session_per_assignment_is_enforced_by_db(): void
    {
        [$employee, $team, $assignment] = $this->fixture();
        $payload = [
            'employee_id' => $employee->id, 'shift_assignment_id' => $assignment->id,
            'team_id' => $team->id, 'policy_type' => 'mobile',
            'work_date' => '2026-10-20', 'timezone' => 'Asia/Jakarta',
            'clock_in_at_utc' => '2026-10-20 02:00:00',
        ];
        AttendanceSession::query()->create($payload);

        $this->expectException(QueryException::class);
        AttendanceSession::query()->create($payload);
    }
}
