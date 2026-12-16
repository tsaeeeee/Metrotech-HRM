@extends('layouts.app')

@section('content')
@php
    $isManagement = in_array($role, [\App\Support\Roles::HR_ADMIN, \App\Support\Roles::EXECUTIVE], true);
    $isHr = $role === \App\Support\Roles::HR_ADMIN;
    $greeting = (int) now('Asia/Jakarta')->format('H') < 12 ? 'Good morning' : ((int) now('Asia/Jakarta')->format('H') < 17 ? 'Good afternoon' : 'Good evening');
    $displayName = trim(explode(' ', trim(auth()->user()->name))[0] ?? '') ?: 'there';
@endphp
<div class="dashboard-v2">
    <section class="hero-card{{ $birthdayToday ? ' birthday-hero' : '' }}" aria-label="Welcome and organization summary">
        <div class="hero-copy">
            <time class="hero-overline" datetime="{{ now('Asia/Jakarta')->toDateString() }}">{{ strtoupper(now('Asia/Jakarta')->format('l, d F Y')) }}</time>
            <h1>{{ $birthdayToday ? 'Happy birthday' : $greeting }}, {{ $displayName }}{{ $birthdayToday ? '!' : '' }} <span class="hero-wave" aria-hidden="true">✦</span></h1>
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
        @if($playBirthday)
            <div class="birthday-flight" aria-hidden="true">
                <i class="birthday-balloon"></i><i class="birthday-balloon"></i>
                @for($piece = 0; $piece < 14; $piece++)
                    <b style="--x:{{ 4 + $piece * 7 }}%;--delay:{{ ($piece * 197) % 720 }}ms"></b>
                @endfor
            </div>
        @endif
    </section>

    @if($birthdayPreview)
        <aside class="birthday-preview-note" role="status">
            <span><strong>Birthday preview</strong> · Only your signed-in account sees this simulation. No NIK, employee records or colleague notifications are changed.</span>
            <span class="birthday-preview-actions">
                <a class="text-link" href="{{ route('calendar.index', ['month'=>$todayDate->format('Y-m'), 'day'=>$todayDate->toDateString(), 'birthday_preview'=>1]) }}">Preview calendar</a>
                <a class="text-link" href="{{ route('dashboard.hr') }}">Exit preview</a>
            </span>
        </aside>
    @endif

    @if($birthdayPeers)
        <aside class="birthday-notice" aria-label="Birthdays today">
            @include('partials.birthday-cake')
            <div><strong>{{ count($birthdayPeers) === 1 ? 'Birthday today' : 'Birthdays today' }}</strong>
                <span>{{ collect($birthdayPeers)->join(', ', ' and ') }}</span>
            </div>
            <a class="text-link" href="{{ route('calendar.index', ['month'=>$todayDate->format('Y-m'), 'day'=>$todayDate->toDateString()]) }}">Calendar @include('partials.icon', ['name'=>'arrow-right'])</a>
        </aside>
    @endif

    @unless($isManagement)
        <div class="personal-dashboard">
        <div class="personal-actions">
    @endunless
    @include('partials.pending-tasks')

    @if($isManagement)
        <section class="dashboard-summary" aria-labelledby="snapshot-title">
            <h2 id="snapshot-title">@include('partials.icon', ['name'=>'chart']) Overview</h2>
            <div class="metric-groups">
                @foreach([['People', 'users', [0, 2]], ['Operations', 'briefcase', [1, 3]]] as [$group, $icon, $indices])
                    <section class="metric-group">
                        <h3><span>@include('partials.icon', ['name'=>$icon])</span>{{ $group }}</h3>
                        <div class="metric-pair">
                            @foreach($indices as $index)
                                @php $item = $overview[$index]; @endphp
                                <a href="{{ $item['url'] }}">
                                    <span>{{ $item['title'] }} @include('partials.icon', ['name'=>'arrow-up-right'])</span>
                                    <strong>{{ number_format($item['count']) }}</strong>
                                </a>
                            @endforeach
                        </div>
                    </section>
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
                    <h2 id="attendance-chart-title">@include('partials.icon',['name'=>'chart']) Attendance Report</h2>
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
                    <a class="text-link att-chart-link" href="{{ route('attendance.review') }}">Attendance records @include('partials.icon', ['name' => 'arrow-right'])</a>
                </div>
            </section>

            @include('calendar.panel')
        </div>
        <script defer src="{{ asset('assets/attendance-trend.js') }}?v=5"></script>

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
    @unless($isManagement)
        </div>
        @include('calendar.panel')
        </div>
    @endunless
</div>
<script defer src="{{ asset('assets/calendar.js') }}?v=3"></script>
@endsection



