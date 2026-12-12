<a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard.*') ? 'current' : '' }}"
    @if(request()->routeIs('dashboard.*')) aria-current="page" @endif>
    @include('partials.icon', ['name' => 'grid']) <span>Dashboard</span>
</a>
<a href="{{ route('calendar.index') }}" class="nav-link {{ request()->routeIs('calendar.*') ? 'current' : '' }}" @if(request()->routeIs('calendar.*')) aria-current="page" @endif>
    @include('partials.icon', ['name'=>'calendar-notes']) <span>My Calendar</span>
</a>
@if(in_array($role, [\App\Support\Roles::HR_ADMIN, \App\Support\Roles::EXECUTIVE], true))
    <button type="button" class="nav-label" aria-expanded="true">Organization @include('partials.icon',['name'=>'chevron-down'])</button>
    <a href="{{ route('divisions.index') }}" class="nav-link {{ request()->routeIs('divisions.*') ? 'current' : '' }}" @if(request()->routeIs('divisions.*')) aria-current="page" @endif>
        @include('partials.icon', ['name'=>'division']) <span>Divisions</span>
    </a>
    <a href="{{ route('departments.index') }}" class="nav-link {{ request()->routeIs('departments.*') ? 'current' : '' }}"
       @if(request()->routeIs('departments.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'layers']) <span>Departments</span>
    </a>
    <a href="{{ route('positions.index') }}" class="nav-link {{ request()->routeIs('positions.*') ? 'current' : '' }}"
       @if(request()->routeIs('positions.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'briefcase']) <span>Positions</span>
    </a>
    <a href="{{ route('employees.index') }}" class="nav-link {{ request()->routeIs('employees.*') ? 'current' : '' }}"
       @if(request()->routeIs('employees.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'users']) <span>Employees</span>
    </a>
@endif
@if(in_array($role, [\App\Support\Roles::HR_ADMIN, \App\Support\Roles::EXECUTIVE, \App\Support\Roles::TEAM_LEAD], true))
    <button type="button" class="nav-label" aria-expanded="true">Operations @include('partials.icon',['name'=>'chevron-down'])</button>
    @if(in_array($role, [\App\Support\Roles::HR_ADMIN, \App\Support\Roles::EXECUTIVE], true))
    <a href="{{ route('teams.index') }}" class="nav-link {{ request()->routeIs('teams.*') ? 'current' : '' }}"
       @if(request()->routeIs('teams.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'team']) <span>Teams</span>
    </a>
    <a href="{{ route('worksites.index') }}" class="nav-link {{ request()->routeIs('worksites.*') ? 'current' : '' }}"
       @if(request()->routeIs('worksites.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'map-pin']) <span>Worksites</span>
    </a>
    @endif
    @if($role === \App\Support\Roles::HR_ADMIN)
    <a href="{{ route('access.index') }}" class="nav-link {{ request()->routeIs('access.*') ? 'current' : '' }}"
       @if(request()->routeIs('access.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'shield']) <span>User Access</span>
    </a>
    @endif
    <a href="{{ route('approvals.index') }}" class="nav-link {{ (request()->routeIs('approvals.*') || request()->routeIs('attendance.cases*')) ? 'current' : '' }}"
       @if(request()->routeIs('approvals.*') || request()->routeIs('attendance.cases*')) aria-current="page" @endif>
        @include('partials.icon', ['name'=>'clipboard-check']) <span>Task</span>
        @if($pendingTasks['total'] > 0)
            <span class="nav-task-count" aria-label="{{ $pendingTasks['total'] }} pending tasks">{{ $pendingTasks['total'] }}</span>
        @endif
    </a>
    @if(in_array($role, [\App\Support\Roles::HR_ADMIN, \App\Support\Roles::EXECUTIVE], true))
    <a href="{{ route('payroll.index') }}" class="nav-link {{ request()->routeIs('payroll.*') ? 'current' : '' }}"
       @if(request()->routeIs('payroll.*')) aria-current="page" @endif>
        @include('partials.icon', ['name'=>'wallet']) <span>Payroll</span>
    </a>
    @endif
@endif
@if(in_array($role, [\App\Support\Roles::EMPLOYEE, \App\Support\Roles::TEAM_LEAD], true))
    <button type="button" class="nav-label" aria-expanded="true">My Workspace @include('partials.icon',['name'=>'chevron-down'])</button>
    @if($role === \App\Support\Roles::EMPLOYEE)
    <a href="{{ route('tasks.index') }}" class="nav-link {{ (request()->routeIs('tasks.index') || request()->routeIs('attendance.cases*')) ? 'current' : '' }}" @if(request()->routeIs('tasks.index') || request()->routeIs('attendance.cases*')) aria-current="page" @endif>
        @include('partials.icon', ['name'=>'shield']) <span>My Tasks</span>
        @if($pendingTasks['total'] > 0)
            <span class="nav-task-count" aria-label="{{ $pendingTasks['total'] }} pending tasks">{{ $pendingTasks['total'] }}</span>
        @endif
    </a>
    @endif
    <a href="{{ route('payroll.index') }}" class="nav-link {{ request()->routeIs('payroll.*') ? 'current' : '' }}" @if(request()->routeIs('payroll.*')) aria-current="page" @endif>
        @include('partials.icon', ['name'=>'wallet']) <span>Payroll</span>
    </a>
    <a href="{{ route('my.profile') }}" class="nav-link {{ request()->routeIs('my.profile') ? 'current' : '' }}"
       @if(request()->routeIs('my.profile')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'users']) <span>My Profile</span>
    </a>
    <a href="{{ route('attendance.index') }}" class="nav-link {{ request()->routeIs('attendance.index') ? 'current' : '' }}"
       @if(request()->routeIs('attendance.index')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'clock']) <span>My Attendance</span>
    </a>
    <a href="{{ route('my.schedule') }}" class="nav-link {{ request()->routeIs('my.schedule') ? 'current' : '' }}"
       @if(request()->routeIs('my.schedule')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'calendar']) <span>My Schedule</span>
    </a>
    @if($role === \App\Support\Roles::TEAM_LEAD)
        <a href="{{ route('attendance.review') }}" class="nav-link {{ request()->routeIs('attendance.review') ? 'current' : '' }}"
           @if(request()->routeIs('attendance.review')) aria-current="page" @endif>
            @include('partials.icon', ['name' => 'activity']) <span>Team Attendance</span>
        </a>
        <a href="{{ route('team.schedule') }}" class="nav-link {{ request()->routeIs('team.schedule') ? 'current' : '' }}"
           @if(request()->routeIs('team.schedule')) aria-current="page" @endif>
            @include('partials.icon', ['name' => 'layers']) <span>Team Schedule</span>
        </a>
    @endif
@endif
@if(config('company_policy.enabled'))
@if(in_array($role,['executive','hr_admin'],true))
<a class="nav-link {{ request()->routeIs('reports.policy') ? 'current' : '' }}" href="{{ route('reports.policy') }}">@include('partials.icon',['name'=>'chart']) <span>Monthly Report</span></a>
@endif
@endif
<button type="button" class="nav-label" aria-expanded="true">Scheduling @include('partials.icon',['name'=>'chevron-down'])</button>
@if(in_array($role, [\App\Support\Roles::HR_ADMIN, \App\Support\Roles::EXECUTIVE], true))
    <a href="{{ route('shift-templates.index') }}" class="nav-link {{ request()->routeIs('shift-templates.*') ? 'current' : '' }}"
       @if(request()->routeIs('shift-templates.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'clock']) <span>Shift Roster</span>
    </a>
    <a href="{{ route('roster-planner.index') }}" class="nav-link {{ request()->routeIs('roster-planner.*') || request()->routeIs('shift-assignments.*') ? 'current' : '' }}"
       @if(request()->routeIs('roster-planner.*') || request()->routeIs('shift-assignments.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'calendar']) <span>Schedule</span>
    </a>
    <a href="{{ route('attendance.review') }}" class="nav-link {{ request()->routeIs('attendance.review') ? 'current' : '' }}"
       @if(request()->routeIs('attendance.review')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'activity']) <span>Attendance Records</span>
    </a>
@endif
@if($role !== \App\Support\Roles::EXECUTIVE)
<a href="{{ route('leave.index') }}" class="nav-link {{ request()->routeIs('leave.*') ? 'current' : '' }}" @if(request()->routeIs('leave.*')) aria-current="page" @endif>
    @include('partials.icon', ['name'=>'umbrella']) <span>Leave</span>
</a>
@endif

