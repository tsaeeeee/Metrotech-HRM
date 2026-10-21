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

        <div class="dashboard-panels dashboard-insights">
            <section class="panel attendance-team-panel" aria-labelledby="attendance-chart-title">
                <div class="panel-heading">
                    <h2 id="attendance-chart-title">@include('partials.icon', ['name' => 'activity']) Attendance by Team</h2>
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
                    <div class="attendance-chart-legend" aria-label="Attendance chart categories">
                        <span><i class="att-color completed"></i>Completed</span>
                        <span><i class="att-color open"></i>Open</span>
                        <span><i class="att-color review"></i>Needs review</span>
                        <span><i class="att-color missing"></i>No punch</span>
                        <span><i class="att-color awaiting"></i>Upcoming</span>
                    </div>
                    @php
                        $totalChart = array_sum($chartTotals);
                        $highest = max([1, ...array_map(fn ($row) => array_sum(array_intersect_key($row, $chartTotals)), $chartRows)]);
                    @endphp
                    @if(!$totalChart)
                        <div class="panel-empty">No scheduled shifts in this period.</div>
                    @else
                        <div class="att-team-chart" role="img" aria-label="Scheduled attendance status breakdown by team">
                            @foreach($chartRows as $teamRow)
                                @php $teamTotal = array_sum(array_intersect_key($teamRow,$chartTotals)); @endphp
                                <div class="att-chart-row" title="{{ $teamRow['name'] }} — {{ $teamTotal }} scheduled">
                                    <span class="att-team-name" title="{{ $teamRow['name'] }}">{{ $teamRow['name'] }}</span>
                                    <div class="att-bar-track" aria-label="{{ $teamRow['name'] }}: {{ $teamRow['completed'] }} completed, {{ $teamRow['open'] }} open, {{ $teamRow['review'] }} needing review, {{ $teamRow['missing'] }} no punch, {{ $teamRow['awaiting'] }} upcoming">
                                        <div class="att-bar-stack" style="width:{{ $teamTotal ? round($teamTotal / $highest * 100,2) : 0 }}%">
                                            @foreach(['completed','open','review','missing','awaiting'] as $statusKey)
                                                @if($teamRow[$statusKey] > 0)
                                                    <span class="att-bar-segment {{ $statusKey }}" style="width:{{ round($teamRow[$statusKey]/$teamTotal*100,2) }}%" title="{{ ucfirst($statusKey) }}: {{ $teamRow[$statusKey] }}"></span>
                                                @endif
                                            @endforeach
                                        </div>
                                    </div>
                                    <span class="att-chart-total">{{ $teamTotal }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="att-chart-summary">
                            <strong>{{ $totalChart }}</strong> scheduled ·
                            <strong>{{ $chartTotals['completed'] }}</strong> completed ·
                            <strong>{{ $chartTotals['review'] + $chartTotals['missing'] }}</strong> issues
                        </div>
                    @endif
                    <details class="hrm-inline-help att-chart-info">
                        <summary>@include('partials.icon', ['name' => 'info']) How statuses are counted</summary>
                        <p>Based on scheduled shifts and recorded attendance, not GPS tracking. “No punch” means the shift has ended without a recorded Clock In; future shifts are “Upcoming”. Counts are not payroll approvals.</p>
                    </details>
                    <a class="text-link att-chart-link" href="{{ route('attendance.review') }}">Attendance records →</a>
                </div>
            </section>

            <section class="panel dashboard-calendar-panel" aria-labelledby="ops-calendar-title">
                <div class="panel-heading">
                    <h2 id="ops-calendar-title">@include('partials.icon', ['name' => 'calendar']) Operations Calendar</h2>
                    <div class="ops-calendar-switch">
                        <a aria-label="Previous month" href="{{ route($isHr ? 'dashboard.hr' : 'dashboard.executive', ['month'=>$month->subMonthNoOverflow()->format('Y-m'),'range'=>$period]) }}">‹</a>
                        <strong>{{ $month->format('M Y') }}</strong>
                        <a aria-label="Next month" href="{{ route($isHr ? 'dashboard.hr' : 'dashboard.executive', ['month'=>$month->addMonthNoOverflow()->format('Y-m'),'range'=>$period]) }}">›</a>
                    </div>
                </div>
                <div class="ops-calendar-body" id="ops-calendar" data-date="{{ $selectedDate }}">
                    <div class="ops-calendar-grid" aria-label="Calendar dates for {{ $month->format('F Y') }}">
                        @foreach(['M','T','W','T','F','S','S'] as $weekday)
                            <span class="ops-weekday" aria-hidden="true">{{ $weekday }}</span>
                        @endforeach
                        @for($n=1;$n<$month->dayOfWeekIso;$n++)
                            <span class="ops-empty-day" aria-hidden="true"></span>
                        @endfor
                        @for($day=1;$day<=$month->daysInMonth;$day++)
                            @php
                                $calendarDate = $month->addDays($day-1)->toDateString();
                                $dailyCounts = $calendarDaily[$calendarDate];
                                $hasNote = isset($calendarNotes[$calendarDate]);
                            @endphp
                            <button type="button" class="ops-calendar-day {{ $calendarDate === $selectedDate ? 'selected' : '' }} {{ $calendarDate === now('Asia/Jakarta')->toDateString() ? 'today' : '' }}"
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
                    weekday:'short',day:'2-digit',month:'short',year:'numeric'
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
