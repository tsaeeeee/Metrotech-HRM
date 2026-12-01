<?php
namespace App\Domain\Workflows;

use App\Models\AttendanceSession;
use App\Models\LeaveRequest;
use App\Models\RosterDayMark;
use App\Models\ShiftAssignment;
use Carbon\CarbonImmutable;

final class WeekSummary
{
    public function build(int $employeeId, int $teamId, string $week): array
    {
        $start = CarbonImmutable::parse($week, 'Asia/Jakarta')->startOfWeek();
        $end = $start->addDays(6)->toDateString();
        $shifts = ShiftAssignment::query()->with(['shiftTemplate', 'worksite'])->where('employee_id', $employeeId)
            ->where('team_id', $teamId)->where('status', 'scheduled')
            ->whereDate('work_date', '>=', $start->toDateString())->whereDate('work_date', '<=', $end)->orderBy('work_date')->get()->keyBy(fn ($s) => $s->work_date->toDateString());
        $sessions = AttendanceSession::query()->with(['punches'=>fn ($q) => $q->orderBy('id')])
            ->whereIn('shift_assignment_id', $shifts->pluck('id'))->get()->keyBy('shift_assignment_id');
        $leaves = LeaveRequest::query()->where('employee_id', $employeeId)->where('team_id', $teamId)
            ->where('status', 'approved')->whereDate('date_from', '<=', $end)->whereDate('date_to', '>=', $start->toDateString())->orderBy('id')->get();
        $marks = RosterDayMark::query()->where('employee_id', $employeeId)
            ->whereDate('work_date', '>=', $start->toDateString())->whereDate('work_date', '<=', $end)->get()->keyBy(fn ($m) => $m->work_date->toDateString());
        $memberships = \App\Models\TeamMembership::query()->where('employee_id', $employeeId)->where('team_id', $teamId)
            ->whereDate('started_at', '<=', $end)->where(fn ($q) => $q->whereNull('ended_at')->orWhereDate('ended_at', '>=', $start->toDateString()))->get();
        $checkedOut = \App\Models\AttendanceCase::whereIn('shift_assignment_id',$shifts->pluck('id'))
            ->where('kind','missing_out')->where('status','approved')->get()->keyBy('shift_assignment_id');
        $rows = [];
        $readyAt = $start->addWeek();
        foreach (range(0, 6) as $offset) {
            $date = $start->addDays($offset)->toDateString();
            $shift = $shifts->get($date);
            $session = $shift ? $sessions->get($shift->id) : null;
            $leave = $leaves->first(fn ($l) => $l->date_from->toDateString() <= $date && $l->date_to->toDateString() >= $date);
            if ($shift && $shift->ends_at_utc->addHours(4)->greaterThan($readyAt)) $readyAt = $shift->ends_at_utc->addHours(4);
            $memberOnDate = $memberships->contains(fn ($m) => $m->started_at->toDateString() <= $date && (!$m->ended_at || $m->ended_at->toDateString() >= $date));
            $flags = [];
            if ($shift) {
                if (!$session) $flags[] = 'Missing attendance';
                elseif ($session->status === 'corrected' && $checkedOut->has($shift->id)) {
                    if ($session->policy_type==='mobile' && $session->effective_minutes < 480) $flags[]='insufficient hours';
                }
                elseif (!$session->clock_out_at_utc) $flags[] = 'Missing clock out';
                elseif ($session->status !== 'valid') $flags[] = str_replace('_', ' ', $session->status);
                foreach ($session?->punches ?? [] as $punch) {
                    foreach ($punch->flags ?? [] as $key => $flag) {
                        // GPS sample age is telemetry, not a correction. Preserve legacy hashes.
                        if ($key === 'client_location_age_ms' && ($session->effective_minutes !== null || $session->late_seconds !== null)) continue;
                        $flags[] = is_scalar($flag) ? (string) $flag : 'GPS review';
                    }
                }
            }
            $rows[] = [
                'date'=>$date, 'shift_id'=>$shift?->id, 'shift'=>$shift?->shiftTemplate?->code,
                'site'=>$shift?->worksite?->name, 'timezone'=>$shift?->timezone ?? 'Asia/Jakarta',
                'starts_at'=>$shift?->starts_at_utc->toIso8601String(), 'ends_at'=>$shift?->ends_at_utc->toIso8601String(),
                'planned_minutes'=>$shift ? (int) (($shift->ends_at_utc->timestamp - $shift->starts_at_utc->timestamp) / 60) : 0,
                'in'=>$session?->clock_in_at_utc?->toIso8601String(), 'out'=>$session?->clock_out_at_utc?->toIso8601String() ?? $checkedOut->get($shift?->id)?->claimed_out?->toIso8601String(),
                ...($session?->unpaid_break_minutes !== null ? ['unpaid_break_minutes'=>(int)$session->unpaid_break_minutes] : []),
                'minutes'=>$session?->effective_minutes ?? $session?->elapsed_minutes ?? 0,
                'label'=>$leave ? LeaveRequest::TYPES[$leave->type] : ($shift ? 'Shift' : ($memberOnDate ? strtoupper($marks->get($date)?->mark ?? '—') : '—')),
                'leave_id'=>$leave?->id, 'flags'=>array_values(array_unique($flags)),
                'punches'=>$session?->punches->map(fn ($p) => [
                    'id'=>$p->id, 'type'=>$p->punch_type, 'at'=>$p->recorded_at_utc->toIso8601String(),
                    'latitude'=>$p->latitude, 'longitude'=>$p->longitude, 'accuracy_m'=>$p->accuracy_m,
                    'distance_m'=>$p->distance_m, 'flags'=>$p->flags,
                ])->all() ?? [],
            ];
        }
        return ['rows'=>$rows, 'hash'=>hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR)),
            'ready'=>CarbonImmutable::now()->greaterThan($readyAt), 'ready_at'=>$readyAt];
    }
}
