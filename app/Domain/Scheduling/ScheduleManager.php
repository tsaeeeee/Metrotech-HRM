<?php

namespace App\Domain\Scheduling;

use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\ShiftAssignment;
use App\Models\ShiftTemplate;
use App\Models\Team;
use App\Models\Worksite;
use App\Support\MasterAudit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ScheduleManager
{
    public function save(array $data, int $actorId, ?ShiftAssignment $existing = null): ShiftAssignment
    {
        return DB::transaction(function () use ($data, $actorId, $existing): ShiftAssignment {
            $employee = Employee::query()->lockForUpdate()->findOrFail($data['employee_id']);
            if (!$employee->is_active) {
                $this->reject('employee_id', 'Employee is inactive.');
            }

            $membership = $employee->currentMembership()->with('team')->first();
            $team = $membership?->team;
            if (!$team || !$team->is_active || !in_array($team->policy_type, ['ms', 'mobile'], true)) {
                $this->reject('employee_id', 'Assign the employee to an active MS or Mobile Team first.');
            }

            $template = ShiftTemplate::query()->lockForUpdate()->findOrFail($data['shift_template_id']);
            if (!$template->is_active) {
                $this->reject('shift_template_id', 'Select an active shift template.');
            }

            if ($team->policy_type === Team::POLICY_MOBILE && $template->duration_minutes < 480) {
                $this->reject('shift_template_id', 'Mobile Team requires a planned shift of at least 8 hours.');
            }

            $worksite = isset($data['worksite_id']) ?
                Worksite::query()->findOrFail($data['worksite_id']) : null;

            if ($team->policy_type === Team::POLICY_MS && (!$worksite || !$worksite->is_active)) {
                $this->reject('worksite_id', 'MS Team requires an active assigned worksite.');
            }
            if ($team->policy_type === Team::POLICY_MOBILE && $worksite) {
                $this->reject('worksite_id', 'Mobile Team does not require a restricted worksite. Leave it blank.');
            }

            $date = $data['work_date'];
            \App\Domain\Workflows\WorkflowGuard::schedule($employee->id, $date);
            if ($date < CarbonImmutable::today('Asia/Jakarta')->format('Y-m-d')) {
                $this->reject('work_date', 'Scheduling in the past is not supported in this POC.');
            }

            if ($existing && AttendanceSession::query()
                ->where('shift_assignment_id', $existing->id)->exists()) {
                $this->reject('work_date', 'Attendance has already been recorded. This shift cannot be modified.');
            }

            if ($existing && (int) $existing->employee_id !== (int) $employee->id) {
                $this->reject('employee_id', 'To change employees, cancel this shift and create a different assignment.');
            }
            if ($existing && $existing->work_date->format('Y-m-d') !== $date) {
                $this->reject('work_date', 'Work date is fixed for an existing assignment.');
            }

            if (!$existing && ShiftAssignment::query()
                ->where('employee_id', $employee->id)->where('work_date', $date)->exists()) {
                $this->reject('work_date', 'An assignment already exists for this employee and work date. Edit that record instead.');
            }

            if (config('company_policy.enabled')) {
                $week=CarbonImmutable::parse($date,'Asia/Jakarta')->startOfWeek(CarbonImmutable::MONDAY);
                $others=ShiftAssignment::where('employee_id',$employee->id)->where('status','scheduled')
                    ->whereDate('work_date','>=',$week->toDateString())->whereDate('work_date','<=',$week->addDays(6)->toDateString())
                    ->whereDate('work_date','!=',$date)->distinct()->count('work_date');
                if ($others>=5) $this->reject('work_date','Five regular workdays are already scheduled. Mark the rest day and submit a rest-day work request.');
            }
            $timezone = $worksite?->timezone ?? 'Asia/Jakarta';
            [$starts, $ends] = ShiftClock::window($date, $template->start_time, $template->end_time, $timezone);

            $overlap = ShiftAssignment::query()
                ->where('employee_id', $employee->id)
                ->where('status', ShiftAssignment::SCHEDULED)
                ->where('starts_at_utc', '<', $ends)
                ->where('ends_at_utc', '>', $starts)
                ->when($existing, fn ($query) => $query->where('id', '<>', $existing->id))
                ->exists();

            if ($overlap) {
                $this->reject('work_date', 'Shift overlaps another scheduled assignment for this employee.');
            }

            $values = [
                'employee_id' => $employee->id,
                'team_id' => $team->id,
                'shift_template_id' => $template->id,
                'worksite_id' => $worksite?->id,
                'work_date' => $date,
                'timezone' => $timezone,
                'policy_type' => $team->policy_type,
                'starts_at_utc' => $starts,
                'ends_at_utc' => $ends,
                'status' => ShiftAssignment::SCHEDULED,
                'cancelled_at' => null,
                'cancelled_by' => null,
            ];

            if ($existing) {
                $before = $existing->getAttributes();
                $existing->update($values);
                MasterAudit::record($existing, 'updated', $before);
                return $existing;
            }

            $assignment = ShiftAssignment::query()->create([
                ...$values, 'assigned_by' => $actorId,
            ]);
            MasterAudit::record($assignment, 'created');

            return $assignment;
        });
    }

    public function cancel(ShiftAssignment $assignment, int $actorId): void
    {
        DB::transaction(function () use ($assignment, $actorId): void {
            Employee::query()->lockForUpdate()->findOrFail($assignment->employee_id);
            $locked = ShiftAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            \App\Domain\Workflows\WorkflowGuard::schedule($locked->employee_id, $locked->work_date->toDateString());

            if (AttendanceSession::query()
                ->where('shift_assignment_id', $locked->id)->exists()) {
                $this->reject('work_date', 'Attendance has already been recorded. This shift cannot be cancelled.');
            }

            if ($locked->status !== ShiftAssignment::SCHEDULED) {
                $this->reject('status', 'Assignment is already cancelled.');
            }
            if ($locked->work_date->format('Y-m-d') < CarbonImmutable::today('Asia/Jakarta')->format('Y-m-d')) {
                $this->reject('work_date', 'Past assignments cannot be cancelled from this screen.');
            }

            $before = $locked->getAttributes();
            $locked->update([
                'status' => ShiftAssignment::CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $actorId,
            ]);
            MasterAudit::record($locked, 'updated', $before);
        });
    }

    private function reject(string $field, string $reason): never
    {
        throw ValidationException::withMessages([$field => $reason]);
    }
}
