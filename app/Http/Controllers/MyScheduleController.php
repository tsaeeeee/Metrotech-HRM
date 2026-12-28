<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\RosterDayMark;
use App\Models\ShiftAssignment;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MyScheduleController extends Controller
{
    public function profile(Request $request): View
    {
        return view('access.profile', [
            'title' => 'My Profile',
            'employee' => $request->user()->employee()
                ->with(['position.department', 'currentMembership.team'])->first(),
        ]);
    }

    public function mine(Request $request): View
    {
        $employee = $request->user()->employee()->first();
        $weekStart = $this->week($request);

        $shifts = $employee
            ? ShiftAssignment::query()
                ->with(['team:id,name', 'shiftTemplate:id,name', 'worksite:id,name'])
                ->where('employee_id', $employee->id)
                ->whereDate('work_date', '>=', $weekStart->toDateString())->whereDate('work_date', '<=', $weekStart->addDays(6)->toDateString())
                ->orderBy('work_date')->get()
            : collect();

        return view('access.schedule', [
            'title' => 'My Schedule',
            'weekStart' => $weekStart, 'shifts' => $shifts,
            'standby' => $this->standby($weekStart)->where('employee_id', $employee?->id ?? 0)->get(),
            'type' => 'personal', 'linked' => $employee !== null,
            'leaves' => $this->leaves($request, $weekStart, false),
        ]);
    }

    public function team(Request $request): View
    {
        $weekStart = $this->week($request);
        $teamIds = $request->user()->leadTeams()->where('is_active', true)->pluck('teams.id')->all();

        $shifts = ShiftAssignment::query()
            ->with(['employee:id,full_name,employee_number', 'team:id,name', 'shiftTemplate:id,name', 'worksite:id,name'])
            ->whereIn('team_id', $teamIds)
            ->whereDate('work_date', '>=', $weekStart->toDateString())->whereDate('work_date', '<=', $weekStart->addDays(6)->toDateString())
            ->orderBy('work_date')->orderBy('starts_at_utc')->get();

        return view('access.schedule', [
            'title' => 'Team Schedule', 'weekStart' => $weekStart,
            'shifts' => $shifts, 'standby' => $this->standby($weekStart)->whereHas('employee.currentMembership',
                fn ($q) => $q->whereIn('team_id', $teamIds))->get(),
            'type' => 'team', 'linked' => true,
            'leaves' => $this->leaves($request, $weekStart, true),
        ]);
    }

    private function standby(CarbonImmutable $week)
    {
        return RosterDayMark::with('employee.currentMembership.team')->where('mark', 'oncall')
            ->whereDate('work_date', '>=', $week->toDateString())
            ->whereDate('work_date', '<=', $week->addDays(6)->toDateString())->orderBy('work_date');
    }

    private function leaves(Request $request, CarbonImmutable $week, bool $team)
    {
        return \App\Models\LeaveRequest::query()->with(['employee','team'])->where('status', 'approved')
            ->when($team, fn ($q) => $q->whereIn('team_id', $request->user()->leadTeams()->select('teams.id')),
                fn ($q) => $q->where('employee_id', $request->user()->employee()->value('id') ?? 0))
            ->whereDate('date_from', '<=', $week->addDays(6)->toDateString())->whereDate('date_to', '>=', $week->toDateString())
            ->orderBy('date_from')->get();
    }

    private function week(Request $request): CarbonImmutable
    {
        $request->validate(['week' => ['nullable', 'date_format:Y-m-d']]);
        $date = $request->query('week', now('Asia/Jakarta')->toDateString());
        return CarbonImmutable::parse($date, 'Asia/Jakarta')->startOfWeek();
    }
}
