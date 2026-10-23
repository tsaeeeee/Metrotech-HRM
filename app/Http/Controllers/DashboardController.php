<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\ShiftAssignment;
use App\Support\AttendanceDashboard;
use App\Models\ShiftTemplate;
use App\Models\Team;
use App\Models\Worksite;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        return redirect()->route($request->user()->dashboardRoute());
    }

    public function executive(Request $request, AttendanceDashboard $stats): View
    {
        return $this->view(Roles::EXECUTIVE, 'Executive Dashboard', $request, $stats);
    }

    public function hr(Request $request, AttendanceDashboard $stats): View
    {
        return $this->view(Roles::HR_ADMIN, 'HR Dashboard', $request, $stats);
    }

    public function team(): View
    {
        return $this->view(Roles::TEAM_LEAD, 'Team Dashboard');
    }

    public function employee(): View
    {
        return $this->view(Roles::EMPLOYEE, 'My Dashboard');
    }

    private function view(string $role, string $title, ?Request $request = null, ?AttendanceDashboard $stats = null): View
    {
        $management = in_array($role, [Roles::HR_ADMIN, Roles::EXECUTIVE], true);
        $overview = [];
        $todayShiftCount = 0;
        $chartRows = [];
        $chartTotals = [];
        $attendanceTrend = [];
        $calendarDaily = [];
        $calendarNotes = [];
        $period = 'week';
        $month = CarbonImmutable::today('Asia/Jakarta')->startOfMonth();
        $selectedDate = CarbonImmutable::today('Asia/Jakarta')->toDateString();

        if ($management) {
            $todayDate = CarbonImmutable::today('Asia/Jakarta');
            $today = $todayDate->toDateString();
            $filters = $request?->validate([
                'range' => ['nullable','in:today,week,month'],
                'month' => ['nullable','date_format:Y-m'],
                'day' => ['nullable','date_format:Y-m-d'],
            ]) ?? [];
            $period = $filters['range'] ?? 'week';
            $month = isset($filters['month'])
                ? CarbonImmutable::createFromFormat('!Y-m', $filters['month'])->startOfMonth()
                : $todayDate->startOfMonth();
            $selectedDate = $filters['day'] ?? ($todayDate->format('Y-m') === $month->format('Y-m')
                ? $today : $month->toDateString());
            if (substr($selectedDate,0,7) !== $month->format('Y-m')) {
                $selectedDate = $month->toDateString();
            }
            $numbers = ($stats ?? app(AttendanceDashboard::class))->forPeriod($period, $todayDate, $month);
            $chartRows = $numbers['chartRows'];
            $chartTotals = $numbers['chartTotals'];
            $attendanceTrend = $numbers['attendanceTrend'];
            $calendarDaily = $numbers['calendarDaily'];
            $calendarNotes = $numbers['calendarNotes'];

            $todayShiftCount = ShiftAssignment::query()
                ->whereDate('work_date', $today)
                ->where('status', ShiftAssignment::SCHEDULED)
                ->count();

            $overview = [
                ['title' => 'Total Employees', 'count' => Employee::query()->count(), 'url' => route('employees.index'), 'icon' => 'users', 'note' => 'Registered profiles'],
                ['title' => 'Scheduled Today', 'count' => $todayShiftCount, 'url' => route('roster-planner.index'), 'icon' => 'calendar', 'note' => 'Current work date'],
                ['title' => 'Teams', 'count' => Team::query()->count(), 'url' => route('teams.index'), 'icon' => 'users', 'note' => 'MS and Mobile teams'],
                ['title' => 'Worksites', 'count' => Worksite::query()->count(), 'url' => route('worksites.index'), 'icon' => 'map-pin', 'note' => 'Configured locations'],
                ['title' => 'Departments', 'count' => Department::query()->count(), 'url' => route('departments.index'), 'icon' => 'layers', 'note' => 'Organization units'],
                ['title' => 'Positions', 'count' => Position::query()->count(), 'url' => route('positions.index'), 'icon' => 'briefcase', 'note' => 'Job positions'],
                ['title' => 'Shift Roster', 'count' => ShiftTemplate::query()->count(), 'url' => route('shift-templates.index'), 'icon' => 'clock', 'note' => 'Reusable shift hours'],
                ['title' => 'Scheduled Shifts', 'count' => ShiftAssignment::query()->where('status', 'scheduled')->count(), 'url' => route('roster-planner.index'), 'icon' => 'calendar', 'note' => 'All scheduled records'],
            ];


        }

        $approvalCount=auth()->user()->hasRole('employee') ? null : app(\App\Domain\Workflows\ApprovalInbox::class)->query(auth()->user())->count();
        return view('dashboard', compact(
            'approvalCount',
            'role', 'title', 'overview', 'todayShiftCount', 'chartRows', 'chartTotals',
            'calendarDaily', 'calendarNotes', 'period', 'month', 'selectedDate', 'attendanceTrend'
        ));
    }
}


