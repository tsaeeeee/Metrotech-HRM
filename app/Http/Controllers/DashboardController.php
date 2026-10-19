<?php

namespace App\Http\Controllers;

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
        return $this->view(Roles::EXECUTIVE, 'Executive Dashboard', 'Corporate oversight');
    }

    public function hr(): View
    {
        return $this->view(Roles::HR_ADMIN, 'HR Dashboard', 'People operations');
    }

    public function team(): View
    {
        return $this->view(Roles::TEAM_LEAD, 'Team Dashboard', 'Team operations');
    }

    public function employee(): View
    {
        return $this->view(Roles::EMPLOYEE, 'My Dashboard', 'Personal workspace');
    }

    private function view(string $role, string $title, string $area): View
    {
        return view('dashboard', compact('role', 'title', 'area'));
    }
}
