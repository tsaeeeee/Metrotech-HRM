<?php

namespace App\Domain\Scheduling;

use App\Domain\Workflows\WorkflowGuard;
use App\Models\AttendanceCase;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\RosterDayMark;
use App\Models\ShiftAssignment;
use App\Models\ShiftTemplate;
use App\Models\Team;
use App\Support\MasterAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RosterChanges
{
    public function __construct(private RosterDay $day, private ScheduleManager $manager) {}

    // Both entry points run inside the initiating HR transaction.
    public function sync(Employee $employee, int $target, int $actor, ?int $previous = null): string
    {
        $team = $employee->currentMembership()->with('team')->first()?->team;
        if (!$employee->is_active || !$team?->is_active || $team->id !== $target) {
            WorkflowGuard::reject('The team changed. Refresh Schedule first.');
        }
        $shifts = $this->upcoming()->where('employee_id', $employee->id)
            ->when($previous, fn ($q) => $q->where('team_id', $previous))
            ->where(fn ($q) => $q->where('team_id', '!=', $target)->orWhere('policy_type', '!=', $team->policy_type))
            ->with(['worksite', 'shiftTemplate'])->lockForUpdate()->get();
        $count = 0;
        foreach ($shifts as $shift) {
            $date = $shift->work_date->toDateString();
            $mobile = $team->policy_type === Team::POLICY_MOBILE;
            $template = $shift->shiftTemplate;
            $site = $mobile ? null : $shift->worksite;
            if (!$template?->is_active || ($mobile && $template->duration_minutes < 480)
                || (!$mobile && !$site?->is_active) || now('UTC')->gt($shift->clockInDeadline())
                || $this->reserved($shift) || RosterDayMark::where('employee_id', $employee->id)->whereDate('work_date', $date)->exists()) {
                continue;
            }
            // Never move the planned times when the destination has another timezone.
            $window = ShiftClock::window($date, $template->start_time, $template->end_time, $site?->timezone ?? 'Asia/Jakarta');
            if ($window !== [$shift->starts_at_utc->toDateTimeString(), $shift->ends_at_utc->toDateTimeString()]) continue;

            try {
                DB::transaction(fn () => $this->apply($shift, $team->id, 'SHIFT_'.$template->id, $actor, $site?->id));
                $count++;
            } catch (ValidationException $e) {
                // Keep this date unchanged for explicit HR review, without losing the transfer.
                continue;
            }
        }
        $action = config('company_policy.enabled') ? 'submitted for approval' : 'updated';
        return "$count shifts $action. ".($shifts->count() - $count).' unchanged (review in Schedule).';
    }

    public function retire(ShiftTemplate $template, int $actor): string
    {
        $locked = ShiftTemplate::lockForUpdate()->findOrFail($template->id);
        $shifts = $this->upcoming()->where('shift_template_id', $template->id)
            ->where('starts_at_utc', '>', now('UTC'))->lockForUpdate()->get();
        $pending = AttendanceCase::where('kind', 'schedule')->whereIn('status', ['pending', 'reviewed'])->get();
        if ($pending->contains(fn ($c) => ($c->proposed_roster['code'] ?? null) === 'SHIFT_'.$template->id)) {
            WorkflowGuard::reject('Resolve pending changes to this shift code before deleting it.');
        }
        foreach ($shifts as $shift) {
            if ($this->reserved($shift)) {
                WorkflowGuard::reject('Resolve pending attendance or leave for '.$shift->work_date->toDateString().' before deleting this shift.');
            }
            $team = $shift->employee->currentMembership()->value('team_id');
            if (!$team) WorkflowGuard::reject('Review employees without an active team before deleting this shift.');
            $this->apply($shift, $team, 'ONCALL', $actor);
        }
        $before = $locked->getAttributes();
        $locked->update(['is_active' => false]);
        $locked->delete();
        MasterAudit::record($locked, 'deleted', $before);
        return 'Shift deleted. '.$shifts->count().' ONCALL changes '.(config('company_policy.enabled') ? 'submitted for approval.' : 'applied.');
    }

    private function upcoming()
    {
        return ShiftAssignment::where('status', ShiftAssignment::SCHEDULED)
            ->whereDate('work_date', '>=', now('Asia/Jakarta')->toDateString())
            ->whereNotIn('id', AttendanceSession::select('shift_assignment_id'))->orderBy('id');
    }

    private function reserved(ShiftAssignment $shift): bool
    {
        $date = $shift->work_date->toDateString();
        return AttendanceCase::where('employee_id', $shift->employee_id)->whereDate('work_date', $date)
            ->whereIn('status', ['pending', 'reviewed'])->exists()
            || LeaveRequest::where('employee_id', $shift->employee_id)->whereIn('status', ['pending', 'reviewed', 'approved'])
                ->whereDate('date_from', '<=', $date)->whereDate('date_to', '>=', $date)->exists();
    }

    private function apply(ShiftAssignment $shift, int $team, string $code, int $actor, ?int $site = null): void
    {
        $this->day->apply([
            'team' => $team, 'employee_id' => $shift->employee_id, 'code' => $code,
            'work_date' => $shift->work_date->toDateString(), 'worksite_id' => $site,
        ], $actor, $this->manager);
    }
}
