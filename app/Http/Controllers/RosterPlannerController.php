<?php

namespace App\Http\Controllers;

use App\Domain\Scheduling\ScheduleManager;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\RosterDayMark;
use App\Models\ShiftAssignment;
use App\Models\ShiftTemplate;
use App\Models\Team;
use App\Models\Worksite;
use App\Support\MasterAudit;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RosterPlannerController extends Controller
{
    public function sync(Request $request, Employee $employee, \App\Domain\Scheduling\RosterChanges $changes): RedirectResponse
    {
        $request->validate(['team' => ['required', 'integer']]);
        $result = DB::transaction(fn () => $changes->sync(Employee::lockForUpdate()->findOrFail($employee->id),
            $request->integer('team'), $request->user()->id));
        return back()->with('success', $result);
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'team' => ['nullable', 'integer', Rule::exists('teams', 'id')],
        ]);
        $month = $filters['month'] ?? now('Asia/Jakarta')->format('Y-m');
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $month.'-01', 'Asia/Jakarta')->startOfMonth();
        $end = $start->endOfMonth();
        $teams = Team::query()->where('is_active', true)->orderBy('name')->get();
        $teamId = (int) ($filters['team'] ?? 0);

        // Show current active team membership; historical shifts remain preserved in DB.
        $employees = Employee::query()->where('is_active', true)
            ->with('currentMembership.team')
            ->whereHas('currentMembership.team', fn ($q) => $q->where('is_active', true))
            ->when($teamId, fn ($q) => $q->whereHas('currentMembership', fn ($m) => $m->where('team_id', $teamId)))
            ->orderBy('full_name')->get(['id', 'full_name', 'employee_number']);

        $employeeIds = $employees->pluck('id')->all();
        $assignments = ShiftAssignment::query()->with(['shiftTemplate:id,code,duration_minutes', 'worksite:id,name'])
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', '>=', $start->toDateString())->whereDate('work_date', '<=', $end->toDateString())
            ->get();
        $marks = RosterDayMark::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', '>=', $start->toDateString())->whereDate('work_date', '<=', $end->toDateString())
            ->get();

        $employeeMap = $employees->keyBy('id');
        $recorded = AttendanceSession::whereIn('shift_assignment_id', $assignments->pluck('id'))
            ->pluck('shift_assignment_id')->flip();
        $mismatches = $assignments->where('status', 'scheduled')
            ->filter(fn ($s) => !isset($recorded[$s->id]) && $s->clockInDeadline()->isFuture()
                && $s->work_date->toDateString() >= now('Asia/Jakarta')->toDateString()
                && !$s->matchesActiveTeam($employeeMap->get($s->employee_id)?->currentMembership?->team))
            ->pluck('employee_id')->flip();
        $calendar = [];
        $totals = [];
        $coverage = [];
        foreach ($employees as $employee) {
            $totals[$employee->id] = ['shifts' => 0, 'minutes' => 0];
        }

        foreach ($assignments as $assignment) {
            $key = $assignment->employee_id.'|'.$assignment->work_date->format('Y-m-d');
            $calendar[$key] = ['assignment' => $assignment, 'mark' => null];
            if ($assignment->status === ShiftAssignment::SCHEDULED) {
                $minutes = (int) round(($assignment->ends_at_utc->getTimestamp() - $assignment->starts_at_utc->getTimestamp()) / 60);
                $totals[$assignment->employee_id]['shifts']++;
                $totals[$assignment->employee_id]['minutes'] += max(0, $minutes);
                $dateKey = $assignment->work_date->format('Y-m-d');
                $coverage[$dateKey] = ($coverage[$dateKey] ?? 0) + 1;
            }
        }
        foreach ($marks as $mark) {
            $key = $mark->employee_id.'|'.$mark->work_date->format('Y-m-d');
            $calendar[$key] ??= ['assignment' => null, 'mark' => null];
            $calendar[$key]['mark'] = $mark->mark;
        }

        $leaves = \App\Models\LeaveRequest::query()->where('status', 'approved')->whereIn('employee_id', $employeeIds)
            ->whereDate('date_from', '<=', $end->toDateString())->whereDate('date_to', '>=', $start->toDateString())->get();
        foreach ($leaves as $leave) {
            for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
                if ($day->toDateString() < $leave->date_from->toDateString() || $day->toDateString() > $leave->date_to->toDateString()) continue;
                $key = $leave->employee_id.'|'.$day->toDateString();
                $calendar[$key] ??= ['assignment'=>null, 'mark'=>null];
                $calendar[$key]['leave'] = $leave;
            }
        }

        return view('scheduling.planner.index', [
            'title' => 'Schedule', 'start' => $start, 'end' => $end,
            'month' => $month, 'days' => range(1, $start->daysInMonth),
            'teams' => $teams, 'teamId' => $teamId,
            'currentTeam' => $teams->firstWhere('id', $teamId),
            'employees' => $employees, 'calendar' => $calendar, 'mismatches' => $mismatches,
            'totals' => $totals, 'coverage' => $coverage,
            'templates' => ShiftTemplate::query()->where('is_active', true)->orderBy('start_time')->get(),
            'worksites' => Worksite::query()->where('is_active', true)->orderBy('name')->get(),
            'canManage' => $request->user()->hasRole('hr_admin'),
        ]);
    }

    public function save(Request $request, ScheduleManager $manager): RedirectResponse
    {
        $data = $this->validateEntry($request);
        DB::transaction(fn () => app(\App\Domain\Scheduling\RosterDay::class)->apply($data, $request->user()->id, $manager));

        return $this->backToMonth($data, 'Roster cell updated.');
    }


    /**
     * Atomic editing of selected calendar cells. No implicit rectangular writes:
     * the server changes exactly the employee+date pairs submitted by the user.
     */
    public function saveCells(Request $request, ScheduleManager $manager): RedirectResponse
    {
        $data = $request->validate([
            'team' => ['nullable', 'integer', Rule::exists('teams', 'id')],
            'month' => ['required', 'date_format:Y-m'],
            'code' => ['required', 'string', 'max:40'],
            'worksite_id' => ['nullable', 'integer', Rule::exists('worksites', 'id')],
            'cells' => ['required', 'array', 'min:1', 'max:400'],
            'cells.*.employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'cells.*.work_date' => ['required', 'date_format:Y-m-d'],
            'cells.*.team' => ['required_without:team', 'integer', Rule::exists('teams', 'id')],
        ]);

        if (!in_array($data['code'], ['OFF', 'ONCALL', 'CLEAR'], true)
            && !preg_match('/^SHIFT_[1-9][0-9]*$/D', $data['code'])) {
            throw ValidationException::withMessages(['code' => 'Choose an available shift code.']);
        }

        $seen = [];
        foreach ($data['cells'] as $cell) {
            $key = $cell['employee_id'].'|'.$cell['work_date'];
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['cells' => 'The selection contains duplicate calendar cells.']);
            }
            $seen[$key] = true;

            if (substr($cell['work_date'], 0, 7) !== $data['month']) {
                throw ValidationException::withMessages(['cells' => 'All selected dates must be within the displayed month.']);
            }
        }

        DB::transaction(function () use ($data, $request, $manager): void {
            foreach ($data['cells'] as $cell) {
                app(\App\Domain\Scheduling\RosterDay::class)->apply([
                    ...$data, 'employee_id' => $cell['employee_id'],
                    'work_date' => $cell['work_date'],
                    'team' => $data['team'] ?? $cell['team'],
                ], (int) $request->user()->id, $manager);
            }
        });

        $count = count($data['cells']);
        return $this->backToMonth($data, $count.' calendar '.($count === 1 ? 'cell' : 'cells').' updated.');
    }

    public function fillRange(Request $request, ScheduleManager $manager): RedirectResponse
    {
        $data = $this->validateEntry($request, true);
        $first = CarbonImmutable::parse($data['date_from'], 'Asia/Jakarta');
        $last = CarbonImmutable::parse($data['date_to'], 'Asia/Jakarta');
        if ($last->lessThan($first) || $first->format('Y-m') !== $data['month']
            || $last->format('Y-m') !== $data['month'] || $first->diffInDays($last) > 30) {
            throw ValidationException::withMessages(['date_to' => 'Select a valid date range within the displayed month (up to 31 days).']);
        }

        DB::transaction(function () use ($first, $last, $data, $request, $manager): void {
            for ($date = $first; $date->lessThanOrEqualTo($last); $date = $date->addDay()) {
                app(\App\Domain\Scheduling\RosterDay::class)->apply([...$data, 'work_date' => $date->toDateString()], $request->user()->id, $manager);
            }
        });

        return $this->backToMonth($data, 'Roster range updated successfully.');
    }

    private function validateEntry(Request $request, bool $range = false): array
    {
        $rules = [
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'team' => ['required', 'integer', Rule::exists('teams', 'id')],
            'month' => ['required', 'date_format:Y-m'],
            'code' => ['required', 'string', 'max:40'],
            'worksite_id' => ['nullable', 'integer', Rule::exists('worksites', 'id')],
        ];
        if ($range) {
            $rules['date_from'] = ['required', 'date_format:Y-m-d'];
            $rules['date_to'] = ['required', 'date_format:Y-m-d'];
        } else {
            $rules['work_date'] = ['required', 'date_format:Y-m-d'];
        }
        $data = $request->validate($rules);
        $date = $range ? $data['date_from'] : $data['work_date'];
        if (substr($date, 0, 7) !== $data['month']) {
            throw ValidationException::withMessages(['work_date' => 'Date is outside the selected month.']);
        }
        if ($data['code'] !== 'OFF' && $data['code'] !== 'ONCALL' && $data['code'] !== 'CLEAR'
            && !preg_match('/^SHIFT_[1-9][0-9]*$/D', $data['code'])) {
            throw ValidationException::withMessages(['code' => 'Invalid roster code.']);
        }

        return $data;
    }

    private function backToMonth(array $data, string $message): RedirectResponse
    {
        return redirect()->route('roster-planner.index', [
            'month' => $data['month'], 'team' => $data['team'] ?? null,
        ])->with('success', config('company_policy.enabled') ? 'Roster processed. Changes to existing days go to Attendance Requests for approval.' : $message);
    }
}
