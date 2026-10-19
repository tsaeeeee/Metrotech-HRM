<a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard.*') ? 'current' : '' }}"
    @if(request()->routeIs('dashboard.*')) aria-current="page" @endif>
    @include('partials.icon', ['name' => 'grid']) <span>Dashboard</span>
</a>
@if(in_array($role, [\App\Support\Roles::HR_ADMIN, \App\Support\Roles::EXECUTIVE], true))
    <div class="nav-label">Organization</div>
    <a href="{{ route('employees.index') }}" class="nav-link {{ request()->routeIs('employees.*') ? 'current' : '' }}"
       @if(request()->routeIs('employees.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'users']) <span>Employees</span>
    </a>
    <a href="{{ route('departments.index') }}" class="nav-link {{ request()->routeIs('departments.*') ? 'current' : '' }}"
       @if(request()->routeIs('departments.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'layers']) <span>Departments</span>
    </a>
    <a href="{{ route('positions.index') }}" class="nav-link {{ request()->routeIs('positions.*') ? 'current' : '' }}"
       @if(request()->routeIs('positions.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'briefcase']) <span>Positions</span>
    </a>
    <div class="nav-label">Operations</div>
    <a href="{{ route('teams.index') }}" class="nav-link {{ request()->routeIs('teams.*') ? 'current' : '' }}"
       @if(request()->routeIs('teams.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'users']) <span>Teams</span>
    </a>
    <a href="{{ route('worksites.index') }}" class="nav-link {{ request()->routeIs('worksites.*') ? 'current' : '' }}"
       @if(request()->routeIs('worksites.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'map-pin']) <span>Worksites</span>
    </a>
    <div class="nav-label">Scheduling</div>
    <a href="{{ route('shift-templates.index') }}" class="nav-link {{ request()->routeIs('shift-templates.*') ? 'current' : '' }}"
       @if(request()->routeIs('shift-templates.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'clock']) <span>Shift Templates</span>
    </a>
    <a href="{{ route('shift-assignments.index') }}" class="nav-link {{ request()->routeIs('shift-assignments.*') ? 'current' : '' }}"
       @if(request()->routeIs('shift-assignments.*')) aria-current="page" @endif>
        @include('partials.icon', ['name' => 'calendar']) <span>Shift Roster</span>
    </a>
@endif
