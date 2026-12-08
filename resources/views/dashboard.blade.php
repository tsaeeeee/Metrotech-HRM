@extends('layouts.app')

@section('content')
@php
    $isManagement = in_array($role, [\App\Support\Roles::HR_ADMIN, \App\Support\Roles::EXECUTIVE], true);
    $isHr = $role === \App\Support\Roles::HR_ADMIN;
    $greeting = (int) now('Asia/Jakarta')->format('H') < 12 ? 'Good morning' : ((int) now('Asia/Jakarta')->format('H') < 17 ? 'Good afternoon' : 'Good evening');
    $displayName = trim(explode(' ', trim(auth()->user()->name))[0] ?? '') ?: 'there';
@endphp
<div class="dashboard-v2">
    <section class="hero-card" aria-label="Welcome and organization summary">
        <div class="hero-copy">
            <time class="hero-overline" datetime="{{ now('Asia/Jakarta')->toDateString() }}">{{ strtoupper(now('Asia/Jakarta')->format('l, d F Y')) }}</time>
            <h1>{{ $greeting }}, {{ $displayName }} <span class="hero-wave" aria-hidden="true">✦</span></h1>
            <div class="hero-chips">
                @if($role === \App\Support\Roles::EMPLOYEE)
                    <a class="hero-chip" href="{{ route('leave.index',['request'=>1]) }}">@include('partials.icon',['name'=>'calendar']) Request leave</a>
                @endif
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

    @include('partials.pending-tasks')

    @if($isManagement)
        <section aria-labelledby="snapshot-title">
            <div class="section-heading">
                <h2 id="snapshot-title">Overview</h2>
            </div>
            <div class="overview-grid">
                @foreach(array_slice($overview, 0, 4) as $item)
                    <a class="overview-card" href="{{ $item['url'] }}">
                        <span class="kpi-heading"><span>{{ $item['title'] }}</span><span class="kpi-icon">@include('partials.icon', ['name' => $item['icon']])</span></span>
                        <strong>{{ number_format($item['count']) }}</strong>
                    </a>
                @endforeach
            </div>
        </section>

        @if(session('success'))
            <div class="message success" role="status">{{ session('success') }}</div>
        @endif

        @if($errors->any())<p class="message error" role="alert">{{ $errors->first() }}</p>@endif
        <div class="dashboard-panels dashboard-insights attendance-reference">
            <section class="panel attendance-team-panel" aria-labelledby="attendance-chart-title">
                <div class="panel-heading">
                    <h2 id="attendance-chart-title">Attendance Report</h2>
                    <form class="attendance-period-filter" data-date-filter action="{{ route($isHr ? 'dashboard.hr' : 'dashboard.executive') }}" method="GET">
                        <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                        <div class="attendance-period-control">
                            <label for="attendance-range">Period</label>
                            <select id="attendance-range" name="range" data-range-select>
                                <option value="today" @selected($period === 'today')>Today</option>
                                <option value="week" @selected($period === 'week')>Last 7 days</option>
                                <option value="month" @selected($period === 'month')>Selected month</option>
                                <option value="custom" @selected($period === 'custom')>Custom dates</option>
                            </select>
                        </div>
                        <div class="attendance-date-fields" data-custom-dates @if($period !== 'custom') hidden @endif>
                            <label>From<input type="date" name="from" value="{{ $chartFrom?->toDateString() ?? now('Asia/Jakarta')->subDays(6)->toDateString() }}" data-range-date></label>
                            <label>To<input type="date" name="to" value="{{ $chartTo?->toDateString() ?? now('Asia/Jakarta')->toDateString() }}" data-range-date></label>
                        </div>
                        <noscript><button type="submit" class="button button-outline">Apply</button></noscript>
                    </form>
                </div>
                <div class="attendance-chart-wrap">
                    @include('partials.attendance-trend')
                    <details class="hrm-inline-help att-chart-info trend-report-details">
                        <summary>@include('partials.icon', ['name' => 'info']) Report details</summary>
                        <div class="trend-report-popover" role="region" aria-label="Attendance report details">
                        <div class="trend-data-scroll" role="region" aria-label="Daily attendance report" tabindex="0">
                            <table class="trend-data-table">
                                <caption>Daily attendance · all teams</caption>
                                <thead><tr><th scope="col">Date</th><th scope="col">Scheduled</th><th scope="col">Completed</th><th scope="col">Open</th><th scope="col">Needs review</th><th scope="col">No punch</th><th scope="col">Upcoming</th></tr></thead>
                                <tbody>
                                    @foreach($attendanceTrend as $point)
                                        <tr><th scope="row">{{ $point['label'] }}</th><td>{{ $point['scheduled'] }}</td><td>{{ $point['completed'] ?? '—' }}</td><td>{{ $point['open'] }}</td><td>{{ $point['review'] }}</td><td>{{ $point['missing'] }}</td><td>{{ $point['awaiting'] }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="trend-data-scroll" role="region" aria-label="Attendance totals by team" tabindex="0">
                            <table class="trend-data-table">
                                <caption>Team totals</caption>
                                <thead><tr><th scope="col">Team</th><th scope="col">Completed</th><th scope="col">Open</th><th scope="col">Needs review</th><th scope="col">No punch</th><th scope="col">Upcoming</th></tr></thead>
                                <tbody>
                                    @foreach($chartRows as $teamRow)
                                        <tr><th scope="row">{{ $teamRow['name'] }}</th>@foreach(['completed','open','review','missing','awaiting'] as $statusKey)<td>{{ $teamRow[$statusKey] }}</td>@endforeach</tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        </div>
                    </details>
                    <a class="text-link att-chart-link" href="{{ route('attendance.review') }}">Attendance records @include('partials.icon', ['name' => 'arrow-right'])</a>
                </div>
            </section>

            @include('calendar.panel')
        </div>
        <script defer src="{{ asset('assets/attendance-trend.js') }}?v=4"></script>

    @elseif($role === \App\Support\Roles::TEAM_LEAD)
        <section class="panel role-panel">
            <div class="panel-heading"><h2>@include('partials.icon', ['name' => 'users']) Team Workspace</h2></div>
            <div class="role-panel-content">
                <h2>Team Operations</h2>
                <a class="button button-outline" href="{{ route('attendance.index') }}">@include('partials.icon', ['name' => 'clock']) My Attendance</a>
                <a class="button button-primary" href="{{ route('team.schedule') }}">@include('partials.icon', ['name' => 'calendar']) Open Team Schedule</a>
            </div>
        </section>
    @else
        <section class="panel role-panel">
            <div class="panel-heading"><h2>@include('partials.icon', ['name' => 'clock']) Employee Workspace</h2></div>
            <div class="role-panel-content">
                <h2>Clock In & Clock Out</h2>
                <a class="button button-primary" href="{{ route('attendance.index') }}">@include('partials.icon', ['name' => 'clock']) Open My Attendance</a>
                <a class="button button-outline" href="{{ route('my.schedule') }}">@include('partials.icon', ['name' => 'calendar']) My Schedule</a>
            </div>
        </section>
    @endif
    @unless($isManagement) @include('calendar.panel') @endunless
</div>
<script defer src="{{ asset('assets/calendar.js') }}?v=2"></script>
@endsection



