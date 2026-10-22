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
            'employees' => $employees, 'calendar' => $calendar,
            'totals' => $totals, 'coverage' => $coverage,
            'templates' => ShiftTemplate::query()->where('is_active', true)->orderBy('start_time')->get(),
            'worksites' => Worksite::query()->where('is_active', true)->orderBy('name')->get(),
            'canManage' => $request->user()->hasRole('hr_admin'),
        ]);
    }

    public function save(Request $request, ScheduleManager $manager): RedirectResponse
    {
        $data = $this->validateEntry($request);
        DB::transaction(fn () => $this->applyDay($data, $request->user()->id, $manager));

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
                $this->applyDay([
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
                $this->applyDay([...$data, 'work_date' => $date->toDateString()], $request->user()->id, $manager);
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

    private function applyDay(array $data, int $actorId, ScheduleManager $manager): void
    {
        $employee = Employee::query()->lockForUpdate()->findOrFail($data['employee_id']);
        $team = $employee->currentMembership()->with('team')->first()?->team;
        if (!$employee->is_active || !$team || !$team->is_active
            || (int) $team->id !== (int) $data['team']) {
            throw ValidationException::withMessages(['employee_id' => 'Employee is no longer active in this team. Refresh roster.']);
        }
        $day = $data['work_date'];
        \App\Domain\Workflows\WorkflowGuard::schedule($employee->id, $day);
        if ($day < CarbonImmutable::today('Asia/Jakarta')->toDateString()) {
            throw ValidationException::withMessages(['work_date' => 'Past roster days cannot be edited.']);
        }

        $assignment = ShiftAssignment::query()->lockForUpdate()
            ->where('employee_id', $employee->id)->whereDate('work_date', $day)->first();
        if ($assignment && AttendanceSession::query()->where('shift_assignment_id', $assignment->id)->exists()) {
            throw ValidationException::withMessages(['work_date' => 'Attendance has already been recorded for this shift. It cannot be changed in the planner.']);
        }

        $mark = RosterDayMark::query()->lockForUpdate()
            ->where('employee_id', $employee->id)->whereDate('work_date', $day)->first();

        if (in_array($data['code'], ['OFF', 'ONCALL', 'CLEAR'], true)) {
            if ($assignment && $assignment->status === ShiftAssignment::SCHEDULED) {
                $manager->cancel($assignment, $actorId);
            }
            if ($data['code'] === 'CLEAR') {
                if ($mark) {
                    MasterAudit::record($mark, 'deleted', $mark->getAttributes());
                    $mark->delete();
                }
                return;
            }
            if ($mark) {
                if ($mark->mark !== strtolower($data['code'])) {
                    $before = $mark->getAttributes();
                    $mark->update(['mark' => strtolower($data['code']), 'updated_by' => $actorId]);
                    MasterAudit::record($mark, 'updated', $before);
                }
            } else {
                $mark = RosterDayMark::query()->create([
                    'employee_id' => $employee->id, 'work_date' => $day,
                    'mark' => strtolower($data['code']), 'updated_by' => $actorId,
                ]);
                MasterAudit::record($mark, 'created');
            }
            return;
        }

        $id = (int) substr($data['code'], 6);
        $template = ShiftTemplate::query()->whereKey($id)->where('is_active', true)->first();
        if (!$template) {
            throw ValidationException::withMessages(['code' => 'Select an active shift code.']);
        }
        $siteId = $team->policy_type === Team::POLICY_MS ? ($data['worksite_id'] ?? null) : null;
        $manager->save([
            'employee_id' => $employee->id, 'work_date' => $day,
            'shift_template_id' => $template->id, 'worksite_id' => $siteId,
        ], $actorId, $assignment);

        if ($mark) {
            MasterAudit::record($mark, 'deleted', $mark->getAttributes());
            $mark->delete();
        }
    }

    private function backToMonth(array $data, string $message): RedirectResponse
    {
        return redirect()->route('roster-planner.index', [
            'month' => $data['month'], 'team' => $data['team'] ?? null,
        ])->with('success', $message);
    }
}
