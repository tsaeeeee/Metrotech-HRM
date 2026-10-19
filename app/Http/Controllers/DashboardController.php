<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use App\Models\MasterAuditLog;
use App\Models\Position;
use App\Models\ShiftAssignment;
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

    public function executive(): View
    {
        return $this->view(Roles::EXECUTIVE, 'Executive Dashboard');
    }

    public function hr(): View
    {
        return $this->view(Roles::HR_ADMIN, 'HR Dashboard');
    }

    public function team(): View
    {
        return $this->view(Roles::TEAM_LEAD, 'Team Dashboard');
    }

    public function employee(): View
    {
        return $this->view(Roles::EMPLOYEE, 'My Dashboard');
    }

    private function view(string $role, string $title): View
    {
        $management = in_array($role, [Roles::HR_ADMIN, Roles::EXECUTIVE], true);
        $overview = [];
        $recentActivities = collect();
        $upcomingShifts = collect();
        $todayShiftCount = 0;

        if ($management) {
            $today = CarbonImmutable::today('Asia/Jakarta')->toDateString();

            $todayShiftCount = ShiftAssignment::query()
                ->whereDate('work_date', $today)
                ->where('status', ShiftAssignment::SCHEDULED)
                ->count();

            $overview = [
                ['title' => 'Total Employees', 'count' => Employee::query()->count(), 'url' => route('employees.index'), 'icon' => 'users', 'note' => 'Registered profiles'],
                ['title' => 'Scheduled Today', 'count' => $todayShiftCount, 'url' => route('shift-assignments.index'), 'icon' => 'calendar', 'note' => 'Current work date'],
                ['title' => 'Teams', 'count' => Team::query()->count(), 'url' => route('teams.index'), 'icon' => 'users', 'note' => 'MS and Mobile teams'],
                ['title' => 'Worksites', 'count' => Worksite::query()->count(), 'url' => route('worksites.index'), 'icon' => 'map-pin', 'note' => 'Configured locations'],
                ['title' => 'Departments', 'count' => Department::query()->count(), 'url' => route('departments.index'), 'icon' => 'layers', 'note' => 'Organization units'],
                ['title' => 'Positions', 'count' => Position::query()->count(), 'url' => route('positions.index'), 'icon' => 'briefcase', 'note' => 'Job positions'],
                ['title' => 'Shift Templates', 'count' => ShiftTemplate::query()->count(), 'url' => route('shift-templates.index'), 'icon' => 'clock', 'note' => 'Reusable shift hours'],
                ['title' => 'Scheduled Shifts', 'count' => ShiftAssignment::query()->where('status', 'scheduled')->count(), 'url' => route('shift-assignments.index'), 'icon' => 'calendar', 'note' => 'All scheduled records'],
            ];

            // Show metadata only. Audit "details" can contain employee personal data.
            $recentActivities = MasterAuditLog::query()
                ->select(['id', 'entity', 'action', 'created_at'])
                ->latest('id')->limit(5)->get();

            $upcomingShifts = ShiftAssignment::query()
                ->with(['employee:id,full_name,employee_number', 'team:id,name', 'shiftTemplate:id,name'])
                ->where('status', ShiftAssignment::SCHEDULED)
                ->whereDate('work_date', '>=', $today)
                ->orderBy('work_date')
                ->orderBy('starts_at_utc')
                ->limit(5)->get();
        }

        return view('dashboard', compact(
            'role', 'title', 'overview', 'recentActivities', 'upcomingShifts', 'todayShiftCount'
        ));
    }
}
