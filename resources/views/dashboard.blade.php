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
            <div class="hero-overline">METROTECH / HR MANAGEMENT</div>
            <h1>{{ $greeting }}, {{ $displayName }} <span class="hero-wave" aria-hidden="true">✦</span></h1>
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
                <h2 id="snapshot-title">Overview</h2>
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

        @if(session('success'))
            <div class="message success" role="status">{{ session('success') }}</div>
        @endif

        <div class="dashboard-panels dashboard-insights attendance-reference">
            <section class="panel attendance-team-panel" aria-labelledby="attendance-chart-title">
                <div class="panel-heading">
                    <h2 id="attendance-chart-title">Attendance Report</h2>
                    <form class="attendance-period-filter" action="{{ route($isHr ? 'dashboard.hr' : 'dashboard.executive') }}" method="GET">
                        <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                        <label class="visually-hidden" for="attendance-range">Attendance period</label>
                        <select id="attendance-range" name="range" onchange="this.form.submit()">
                            <option value="today" @selected($period === 'today')>Today</option>
                            <option value="week" @selected($period === 'week')>Last 7 days</option>
                            <option value="month" @selected($period === 'month')>Selected month</option>
                        </select>
                        <noscript><button type="submit" class="button button-outline">Apply</button></noscript>
                    </form>
                </div>
                <div class="attendance-chart-wrap">
                    @include('partials.attendance-trend')
                    <details class="hrm-inline-help att-chart-info trend-report-details">
                        <summary>@include('partials.icon', ['name' => 'info']) Report details</summary>
                        <p>Completed = a valid IN/OUT session, grouped by its roster work date. Future dates are not plotted; upcoming shifts stay separate. Counts are not payroll approvals.</p>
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
                    </details>
                    <a class="text-link att-chart-link" href="{{ route('attendance.review') }}">Attendance records →</a>
                </div>
            </section>

            <section class="panel dashboard-calendar-panel" aria-labelledby="ops-calendar-title">
                <div class="panel-heading">
                    <h2 id="ops-calendar-title">Calendar</h2>
                    <div class="ops-calendar-switch">
                        <a aria-label="Previous month" href="{{ route($isHr ? 'dashboard.hr' : 'dashboard.executive', ['month'=>$month->subMonthNoOverflow()->format('Y-m'),'range'=>$period]) }}">‹</a>
                        <strong>{{ $month->format('F Y') }}</strong>
                        <a aria-label="Next month" href="{{ route($isHr ? 'dashboard.hr' : 'dashboard.executive', ['month'=>$month->addMonthNoOverflow()->format('Y-m'),'range'=>$period]) }}">›</a>
                    </div>
                </div>
                <div class="ops-calendar-body" id="ops-calendar" data-date="{{ $selectedDate }}">
                    <div class="ops-calendar-grid" aria-label="Calendar dates for {{ $month->format('F Y') }}">
                        @foreach(['SUN','MON','TUE','WED','THU','FRI','SAT'] as $weekday)
                            <span class="ops-weekday" aria-hidden="true">{{ $weekday }}</span>
                        @endforeach
                        @for($n=0;$n<$month->dayOfWeek;$n++)
                            <span class="ops-empty-day" aria-hidden="true"></span>
                        @endfor
                        @for($day=1;$day<=$month->daysInMonth;$day++)
                            @php
                                $calendarDate = $month->addDays($day-1)->toDateString();
                                $dailyCounts = $calendarDaily[$calendarDate];
                                $hasNote = isset($calendarNotes[$calendarDate]);
                            @endphp
                            <button type="button" class="ops-calendar-day {{ $month->addDays($day-1)->isWeekend() ? 'weekend' : '' }} {{ $calendarDate === $selectedDate ? 'selected' : '' }} {{ $calendarDate === now('Asia/Jakarta')->toDateString() ? 'today' : '' }}"
                                data-calendar-day="{{ $calendarDate }}"
                                data-scheduled="{{ $dailyCounts['scheduled'] }}"
                                data-completed="{{ $dailyCounts['completed'] }}"
                                data-issues="{{ $dailyCounts['issues'] }}"
                                aria-label="{{ $month->addDays($day-1)->format('d F Y') }}: {{ $dailyCounts['scheduled'] }} shifts, {{ $dailyCounts['issues'] }} issues{{ $hasNote ? ', note' : '' }}"
                                aria-pressed="{{ $calendarDate === $selectedDate ? 'true' : 'false' }}">
                                <span>{{ $day }}</span>
                                @if($hasNote || $dailyCounts['scheduled'] || $dailyCounts['issues'])
                                    <span class="ops-date-dots" aria-hidden="true">
                                        @if($dailyCounts['scheduled'])<i class="scheduled"></i>@endif
                                        @if($dailyCounts['issues'])<i class="issue"></i>@endif
                                        @if($hasNote)<i class="note"></i>@endif
                                    </span>
                                @endif
                            </button>
                        @endfor
                    </div>
                    <div class="ops-calendar-detail" aria-live="polite">
                        <div class="ops-selected-heading">
                            <strong id="ops-selected-date">{{ \Carbon\CarbonImmutable::parse($selectedDate)->format('D, d M Y') }}</strong>
                            <span id="ops-selected-counts">{{ $calendarDaily[$selectedDate]['scheduled'] }} shifts · {{ $calendarDaily[$selectedDate]['completed'] }} completed · {{ $calendarDaily[$selectedDate]['issues'] }} issues</span>
                        </div>
                        @if($isHr)
                            <form action="{{ route('dashboard.notes.save') }}" method="POST" class="ops-note-form">
                                @csrf
                                <input type="hidden" name="note_date" id="ops-note-date" value="{{ $selectedDate }}">
                                <input type="hidden" name="range" value="{{ $period }}">
                                <label for="ops-note-content" class="visually-hidden">Operations note for selected date</label>
                                <input type="text" id="ops-note-content" name="content" maxlength="200"
                                    value="{{ $calendarNotes[$selectedDate] ?? '' }}" placeholder="Add a short note…" autocomplete="off">
                                <button type="submit" class="button button-primary">Save</button>
                            </form>
                        @else
                            <p class="ops-note-readonly" id="ops-note-readonly">{{ $calendarNotes[$selectedDate] ?? 'No note for this date.' }}</p>
                        @endif
                    </div>
                    <div class="ops-calendar-key"><span><i class="scheduled"></i> Shifts</span><span><i class="issue"></i> Issues</span><span><i class="note"></i> Notes</span></div>
                </div>
            </section>
        </div>
        <script defer src="{{ asset('assets/attendance-trend.js') }}?v=1"></script>
        <script>
        (() => {
            const root = document.getElementById('ops-calendar');
            if (!root) return;
            const notes = @json($calendarNotes);
            const dayButtons = [...root.querySelectorAll('[data-calendar-day]')];
            const heading = document.getElementById('ops-selected-date');
            const counts = document.getElementById('ops-selected-counts');
            const editorDate = document.getElementById('ops-note-date');
            const editor = document.getElementById('ops-note-content');
            const readOnly = document.getElementById('ops-note-readonly');
            dayButtons.forEach(button => button.addEventListener('click', () => {
                dayButtons.forEach(day => {
                    const current = day === button;
                    day.classList.toggle('selected',current);
                    day.setAttribute('aria-pressed',current ? 'true' : 'false');
                });
                const date = button.dataset.calendarDay;
                root.dataset.date = date;
                const [year,month,day] = date.split('-').map(Number);
                heading.textContent = new Intl.DateTimeFormat('en-GB',{
                    weekday:'short',day:'2-digit',month:'short',year:'numeric',timeZone:'Asia/Jakarta'
                }).format(new Date(Date.UTC(year,month-1,day,12)));
                counts.textContent = button.dataset.scheduled+' shifts · '+button.dataset.completed+
                    ' completed · '+button.dataset.issues+' issues';
                if (editorDate && editor) {
                    editorDate.value = date;
                    editor.value = notes[date] || '';
                }
                if (readOnly) readOnly.textContent = notes[date] || 'No note for this date.';
            }));
        })();
        </script>

        <section class="workspace-panel" aria-labelledby="workspace-title">
            <div class="section-heading"><h2 id="workspace-title">Workspace</h2></div>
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
</div>
@endsection

