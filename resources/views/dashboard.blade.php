@extends('layouts.app')

@section('content')
@php
    $isManagement = in_array($role, [\App\Support\Roles::HR_ADMIN, \App\Support\Roles::EXECUTIVE], true);
    $isHr = $role === \App\Support\Roles::HR_ADMIN;
    $greeting = (int) now('Asia/Jakarta')->format('H') < 12 ? 'Good morning' : ((int) now('Asia/Jakarta')->format('H') < 17 ? 'Good afternoon' : 'Good evening');
    $displayName = trim(explode(' ', trim(auth()->user()->name))[0] ?? '') ?: 'there';
    $activityNames = [
        'employees' => 'Employee', 'teams' => 'Team', 'team_memberships' => 'Team assignment',
        'departments' => 'Department', 'positions' => 'Position', 'worksites' => 'Worksite',
        'shift_templates' => 'Shift template', 'shift_assignments' => 'Shift roster',
    ];
@endphp
<div class="dashboard-v2">
    <section class="hero-card" aria-label="Welcome and organization summary">
        <div class="hero-copy">
            <div class="hero-overline">METROTECH / HR MANAGEMENT</div>
            <h1>{{ $greeting }}, {{ $displayName }} <span class="hero-wave" aria-hidden="true">✦</span></h1>
            <p>{{ $isManagement ? 'Here is your workforce overview for today.' : 'Your Metrotech workspace is ready.' }}</p>
            <div class="hero-chips">
                @if($isManagement)
                    <span class="hero-chip">@include('partials.icon', ['name' => 'users']) {{ number_format($overview[0]['count']) }} Employees</span>
                    <span class="hero-chip">@include('partials.icon', ['name' => 'calendar']) {{ number_format($todayShiftCount) }} Shifts Today</span>
                @else
                    <span class="hero-chip">@include('partials.icon', ['name' => 'shield']) {{ \App\Support\Roles::label($role) }}</span>
                @endif
            </div>
        </div>
        <div class="hero-art" aria-hidden="true">
            <div class="hero-art-ring hero-art-ring-one"></div>
            <div class="hero-art-ring hero-art-ring-two"></div>
            <div class="hero-art-mark">M</div>
        </div>
    </section>

    @if($isManagement)
        <section aria-labelledby="snapshot-title">
            <div class="section-heading">
                <div><h2 id="snapshot-title">Overview</h2><p>Live records from your Metrotech HRM database</p></div>
                <span class="section-date">{{ now('Asia/Jakarta')->format('D, d M Y') }}</span>
            </div>
            <div class="overview-grid">
                @foreach(array_slice($overview, 0, 4) as $item)
                    <a class="overview-card" href="{{ $item['url'] }}">
                        <span class="kpi-heading"><span>{{ $item['title'] }}</span><span class="kpi-icon">@include('partials.icon', ['name' => $item['icon']])</span></span>
                        <strong>{{ number_format($item['count']) }}</strong>
                        <span class="kpi-bottom">{{ $item['note'] }} <span aria-hidden="true">↗</span></span>
                    </a>
                @endforeach
            </div>
        </section>

        <div class="dashboard-panels">
            <section class="panel activity-panel" aria-labelledby="recent-title">
                <div class="panel-heading">
                    <h2 id="recent-title">@include('partials.icon', ['name' => 'activity']) Recent Activity</h2>
                    <span class="panel-caption">Latest system changes</span>
                </div>
                @forelse($recentActivities as $activity)
                    <div class="activity-row">
                        <span class="activity-icon">@include('partials.icon', ['name' => 'activity'])</span>
                        <div class="activity-description">
                            <strong>{{ $activityNames[$activity->entity] ?? 'Record' }} {{ $activity->action }}</strong>
                            <span>{{ $activity->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</span>
                        </div>
                    </div>
                @empty
                    <div class="panel-empty">No recorded changes yet. Updates to HRM master data will appear here.</div>
                @endforelse
            </section>
            <section class="panel upcoming-panel" aria-labelledby="upcoming-title">
                <div class="panel-heading">
                    <h2 id="upcoming-title">@include('partials.icon', ['name' => 'calendar']) Upcoming Shifts</h2>
                    <a class="text-link" href="{{ route('roster-planner.index') }}">View schedule →</a>
                </div>
                @forelse($upcomingShifts as $shift)
                    <div class="upcoming-row">
                        <span class="shift-date"><strong>{{ $shift->work_date->format('d') }}</strong>{{ $shift->work_date->format('M') }}</span>
                        <div class="shift-description">
                            <strong>{{ $shift->employee?->full_name ?? 'Employee unavailable' }}</strong>
                            <span>{{ $shift->shiftTemplate?->name ?? 'Shift' }} · {{ $shift->team?->name ?? 'Team' }}</span>
                        </div>
                        <span class="shift-time">{{ $shift->starts_at_utc->setTimezone($shift->timezone)->format('H:i') }}</span>
                    </div>
                @empty
                    <div class="panel-empty">No upcoming shifts scheduled.</div>
                @endforelse
            </section>
        </div>

        <section class="workspace-panel" aria-labelledby="workspace-title">
            <div class="section-heading"><div><h2 id="workspace-title">Workspace</h2><p>Explore organization and scheduling</p></div></div>
            <div class="workspace-links">
                @foreach(array_slice($overview, 4) as $item)
                    <a href="{{ $item['url'] }}" class="workspace-link">
                        <span class="workspace-link-icon">@include('partials.icon', ['name' => $item['icon']])</span>
                        <span><strong>{{ $item['title'] }}</strong><small>{{ number_format($item['count']) }} records</small></span>
                        @include('partials.icon', ['name' => 'arrow-right'])
                    </a>
                @endforeach
            </div>
            @if($isHr)
                <div class="quick-actions">
                    <span>Quick actions</span>
                    <a class="button button-primary" href="{{ route('employees.create') }}">@include('partials.icon', ['name' => 'plus']) Add Employee</a>
                    <a class="button button-outline" href="{{ route('roster-planner.index') }}">@include('partials.icon', ['name' => 'calendar']) Open Schedule</a>
                </div>
            @endif
        </section>
    @elseif($role === \App\Support\Roles::TEAM_LEAD)
        <section class="panel role-panel">
            <div class="panel-heading"><h2>@include('partials.icon', ['name' => 'users']) Team Workspace</h2></div>
            <div class="role-panel-content">
                <span class="status">In development</span>
                <h2>Your team's schedule is available</h2>
                <p>View assigned team shifts and recorded attendance. Weekly approvals are coming next.</p>
                <a class="button button-outline" href="{{ route('attendance.index') }}">@include('partials.icon', ['name' => 'clock']) My Attendance</a>
                <a class="button button-primary" href="{{ route('team.schedule') }}">@include('partials.icon', ['name' => 'calendar']) Open Team Schedule</a>
            </div>
        </section>
    @else
        <section class="panel role-panel">
            <div class="panel-heading"><h2>@include('partials.icon', ['name' => 'clock']) Employee Workspace</h2></div>
            <div class="role-panel-content">
                <span class="status">In development</span>
                <h2>Clock In & Clock Out</h2>
                <p>Open your attendance screen to capture a selfie and GPS position on a scheduled shift. This feature is in controlled testing.</p>
                <a class="button button-primary" href="{{ route('attendance.index') }}">@include('partials.icon', ['name' => 'clock']) Open My Attendance</a>
                <a class="button button-outline" href="{{ route('my.schedule') }}">@include('partials.icon', ['name' => 'calendar']) My Schedule</a>
            </div>
        </section>
    @endif
</div>
@endsection
