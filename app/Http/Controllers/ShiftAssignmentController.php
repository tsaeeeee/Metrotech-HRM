<?php

namespace App\Http\Controllers;

use App\Domain\Scheduling\ScheduleManager;
use App\Models\Employee;
use App\Models\ShiftAssignment;
use App\Models\ShiftTemplate;
use App\Models\Team;
use App\Models\Worksite;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShiftAssignmentController extends Controller
{
    public function index(Request $request): View
    {
        $weekStart = CarbonImmutable::today('Asia/Jakarta')->startOfWeek();

        if ($request->filled('week')) {
            $data = $request->validate(['week' => ['required', 'date_format:Y-m-d']]);
            $weekStart = CarbonImmutable::parse($data['week'], 'Asia/Jakarta')->startOfWeek();
        }

        $teamId = $request->integer('team');
        $query = ShiftAssignment::query()
            ->with(['employee', 'team', 'worksite', 'shiftTemplate'])
            ->whereBetween('work_date', [
                $weekStart->format('Y-m-d'), $weekStart->addDays(6)->format('Y-m-d'),
            ])
            ->when($teamId > 0, fn ($q) => $q->where('team_id', $teamId))
            ->orderBy('work_date')->orderBy('starts_at_utc')->orderBy('employee_id');

        return view('scheduling.roster.index', [
            'title' => 'Schedule Details',
            'assignments' => $query->paginate(50)->withQueryString(),
            'teams' => Team::query()->orderBy('name')->get(),
            'teamFilter' => $teamId,
            'weekStart' => $weekStart,
            'weekEnd' => $weekStart->addDays(6),
        ]);
    }

    public function create(): View
    {
        return $this->formView(new ShiftAssignment(), 'Assign Shift');
    }

    public function edit(ShiftAssignment $shiftAssignment): View
    {
        return $this->formView($shiftAssignment, 'Edit Shift Assignment');
    }

    public function store(Request $request, ScheduleManager $manager): RedirectResponse
    {
        if (config('company_policy.enabled')) {
            $d=$this->validated($request);
            $this->policyDay($d,$request->user()->id,'SHIFT_'.$d['shift_template_id']);
            return to_route('roster-planner.index')->with('success','Roster processed. Changes to an existing day require approval.');
        }
        $manager->save($this->validated($request), (int) $request->user()->id);

        return redirect()->route('shift-assignments.index')->with('success', 'Shift assigned.');
    }

    public function update(
        Request $request,
        ShiftAssignment $shiftAssignment,
        ScheduleManager $manager
    ): RedirectResponse {
        if (config('company_policy.enabled')) {
            $d=$this->validated($request);
            abort_unless((int)$d['employee_id']===(int)$shiftAssignment->employee_id && $d['work_date']===$shiftAssignment->work_date->toDateString(),422);
            $this->policyDay($d,$request->user()->id,'SHIFT_'.$d['shift_template_id']);
            return to_route('roster-planner.index')->with('success','Roster processed. Changes to an existing day require approval.');
        }
        $manager->save($this->validated($request), (int) $request->user()->id, $shiftAssignment);

        return redirect()->route('shift-assignments.index', [
            'week' => $shiftAssignment->work_date->format('Y-m-d'),
        ])->with('success', 'Shift updated.');
    }

    public function confirmCancel(ShiftAssignment $shiftAssignment): View
    {
        return view('scheduling.roster.confirm-cancel', [
            'title' => 'Cancel Shift',
            'assignment' => $shiftAssignment->load(['employee', 'shiftTemplate', 'worksite']),
        ]);
    }

    public function cancel(
        Request $request,
        ShiftAssignment $shiftAssignment,
        ScheduleManager $manager
    ): RedirectResponse {
        if (config('company_policy.enabled')) {
            $this->policyDay(['employee_id'=>$shiftAssignment->employee_id,'work_date'=>$shiftAssignment->work_date->toDateString()],$request->user()->id,'CLEAR');
            return to_route('attendance.cases')->with('success','Cancellation submitted for review.');
        }
        $manager->cancel($shiftAssignment, (int) $request->user()->id);

        return redirect()->route('shift-assignments.index', [
            'week' => $shiftAssignment->work_date->format('Y-m-d'),
        ])->with('success', 'Shift cancelled. Record retained for audit.');
    }

    private function policyDay(array $data, int $actorId, string $code): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($data,$actorId,$code) {
            $employee=Employee::lockForUpdate()->findOrFail($data['employee_id']);
            app(\App\Domain\Scheduling\RosterDay::class)->apply([...$data,'team'=>$employee->currentMembership()->value('team_id'),'code'=>$code],$actorId,app(ScheduleManager::class));
        });
    }

    private function formView(ShiftAssignment $assignment, string $title): View
    {
        return view('scheduling.roster.form', [
            'title' => $title,
            'assignment' => $assignment,
            'employees' => Employee::query()
                ->with(['currentMembership.team', 'position.department'])
                ->where('is_active', true)
                ->whereHas('currentMembership.team', fn ($q) => $q->where('is_active', true))
                ->orderBy('full_name')->get(),
            'templates' => ShiftTemplate::query()
                ->where('is_active', true)
                ->when($assignment->shift_template_id, fn ($q) => $q->orWhere('id', $assignment->shift_template_id))
                ->orderBy('name')->get(),
            'worksites' => Worksite::query()
                ->where('is_active', true)
                ->when($assignment->worksite_id, fn ($q) => $q->orWhere('id', $assignment->worksite_id))
                ->orderBy('name')->get(),
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'shift_template_id' => ['required', 'integer', Rule::exists('shift_templates', 'id')],
            'worksite_id' => ['nullable', 'integer', Rule::exists('worksites', 'id')],
            'work_date' => ['required', 'date_format:Y-m-d'],
        ]);
    }
}
