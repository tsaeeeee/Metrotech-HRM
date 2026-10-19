<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Team;
use App\Models\ShiftAssignment;
use App\Models\ShiftTemplate;
use App\Models\Position;
use App\Models\Worksite;
use App\Support\Roles;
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
        $overview = in_array($role, [Roles::HR_ADMIN, Roles::EXECUTIVE], true) ? [
            ['title' => 'Departments', 'count' => Department::query()->count(), 'url' => route('departments.index')],
            ['title' => 'Positions', 'count' => Position::query()->count(), 'url' => route('positions.index')],
            ['title' => 'Employees', 'count' => Employee::query()->count(), 'url' => route('employees.index')],
            ['title' => 'Teams', 'count' => Team::query()->count(), 'url' => route('teams.index')],
            ['title' => 'Worksites', 'count' => Worksite::query()->count(), 'url' => route('worksites.index')],
            ['title' => 'Shift Templates', 'count' => ShiftTemplate::query()->count(), 'url' => route('shift-templates.index')],
            ['title' => 'Scheduled Shifts', 'count' => ShiftAssignment::query()->where('status', 'scheduled')->count(), 'url' => route('shift-assignments.index')],
        ] : [];

        return view('dashboard', compact('role', 'title', 'overview'));
    }
}
