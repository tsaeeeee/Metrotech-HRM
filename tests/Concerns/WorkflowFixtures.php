<?php
namespace Tests\Concerns;

use App\Models\{AttendancePunch, AttendanceSession, Department, Employee, Position, ShiftAssignment, ShiftTemplate, Team, User};
use Carbon\CarbonImmutable;

trait WorkflowFixtures
{
    private function person(int $suffix = 1): array
    {
        $department = Department::query()->firstOrCreate(['code'=>'OPS'], ['name'=>'Operations']);
        $position = Position::query()->firstOrCreate(['department_id'=>$department->id,'name'=>'Engineer']);
        $user = User::factory()->create(['role'=>'employee','is_active'=>true]);
        $employee = Employee::query()->create(['employee_number'=>'WF'.$suffix, 'full_name'=>'Workflow Person '.$suffix,
            'work_email'=>$user->email,'position_id'=>$position->id,'is_active'=>true]);
        $employee->user_id = $user->id; $employee->save();
        $team = Team::query()->create(['code'=>'WF'.$suffix,'name'=>'Workflow Team '.$suffix,'policy_type'=>'mobile','is_active'=>true]);
        $employee->memberships()->create(['team_id'=>$team->id,'started_at'=>'2026-01-01']);
        $template = ShiftTemplate::query()->create(['code'=>'WF'.$suffix,'name'=>'Day shift','start_time'=>'08:00','end_time'=>'16:00','duration_minutes'=>480,'is_active'=>true]);
        $lead = User::factory()->create(['role'=>'team_lead','is_active'=>true]);
        $lead->leadTeams()->attach($team);
        return compact('user','employee','team','template','lead');
    }
    private function shift(array $s, string $date = '2026-11-02', string $start = '08:00', string $end = '16:00'): ShiftAssignment
    {
        [$in, $out] = \App\Domain\Scheduling\ShiftClock::window($date, $start, $end, 'Asia/Jakarta');
        return ShiftAssignment::query()->create(['employee_id'=>$s['employee']->id,'team_id'=>$s['team']->id,
            'shift_template_id'=>$s['template']->id,'work_date'=>$date,'timezone'=>'Asia/Jakarta','policy_type'=>'mobile',
            'starts_at_utc'=>$in,'ends_at_utc'=>$out,'status'=>'scheduled']);
    }
    private function attendance(ShiftAssignment $shift, int $minutes = 480): AttendanceSession
    {
        $session = AttendanceSession::query()->create(['employee_id'=>$shift->employee_id, 'shift_assignment_id'=>$shift->id,
            'team_id'=>$shift->team_id,'policy_type'=>'mobile','work_date'=>$shift->work_date,'timezone'=>$shift->timezone,
            'status'=>$minutes >= 480 ? 'valid' : 'insufficient_hours', 'clock_in_at_utc'=>$shift->starts_at_utc,
            'clock_out_at_utc'=>$shift->starts_at_utc->addMinutes($minutes),'elapsed_minutes'=>$minutes]);
        foreach (['in','out'] as $type) AttendancePunch::query()->create(['attendance_session_id'=>$session->id,'punch_type'=>$type,
            'recorded_at_utc'=>$type === 'in' ? $session->clock_in_at_utc : $session->clock_out_at_utc,
            'latitude'=>-6.2,'longitude'=>106.8,'accuracy_m'=>10,'evidence_private_path'=>'private/test.jpg',
            'evidence_sha256'=>str_repeat('a',64),'flags'=>[]]);
        return $session;
    }
    // Explicit roster coverage for tests focused on allowance and source integrity.
    // Coverage-gap tests do not use this fixture.
    private function standby(array $s, array $dates): Employee
    {
        $employee = Employee::query()->create(['employee_number'=>'COVER-'.$s['employee']->id,
            'full_name'=>'Standby colleague','work_email'=>'cover-'.$s['employee']->id.'@example.invalid','position_id'=>$s['employee']->position_id,'is_active'=>true]);
        $employee->memberships()->create(['team_id'=>$s['team']->id,'started_at'=>'2026-01-01']);
        foreach ($dates as $date) \App\Models\RosterDayMark::query()->create([
            'employee_id'=>$employee->id,'work_date'=>$date,'mark'=>'oncall']);
        return $employee;
    }
    private function cancelApprovedLeave(array $s, $leave): void
    {
        $this->actingAs($s['user'])->post(route('leave.cancellation',$leave),['reason'=>'Plans changed before leave starts'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $case = \App\Models\AttendanceCase::where('leave_request_id',$leave->id)->latest('id')->firstOrFail();
        $this->actingAs($s['lead'])->post(route('attendance.cases.decide',$case),['action'=>'approve'])
            ->assertRedirect()->assertSessionHasNoErrors();
    }
    private function role(string $role): User { return User::factory()->create(['role'=>$role,'is_active'=>true]); }
    private function leavePayload(array $s, array $extra = []): array
    {
        return [...['employee_id'=>$s['employee']->id,'type'=>'permission','date_from'=>'2026-11-16','date_to'=>'2026-11-17','reason'=>'Family event'],...$extra];
    }
    private function leaveAction($user, $leave, string $action, array $extra = [])
    {
        return $this->actingAs($user)->post(route('leave.transition',$leave), [...['version'=>$leave->fresh()->version,'action'=>$action],...$extra]);
    }
}
