@extends('layouts.app')

@section('content')
<header class="page-header page-header-actions">
    <div>
        <h1>Monthly Roster Planner</h1>
        <p class="roster-subtitle">Click a day to assign a shift. Every change uses the existing scheduling validation.</p>
    </div>
    <a class="button button-outline" href="{{ route('shift-templates.index') }}">Manage Shift Codes</a>
</header>

@if(session('success'))<div class="message success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())
<div class="message error" role="alert"><strong>Nothing was changed.</strong>
<ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

<div class="roster-planner-toolbar">
    <div class="planner-period">
        <a class="button button-outline" aria-label="Previous month" href="{{ route('roster-planner.index', ['month'=>$start->subMonthNoOverflow()->format('Y-m'), 'team'=>$teamId ?: null]) }}">←</a>
        <strong>{{ $start->format('F Y') }}</strong>
        <a class="button button-outline" aria-label="Next month" href="{{ route('roster-planner.index', ['month'=>$start->addMonthNoOverflow()->format('Y-m'), 'team'=>$teamId ?: null]) }}">→</a>
    </div>
    <form method="GET" action="{{ route('roster-planner.index') }}" class="roster-planner-filter">
        <label for="planner-month">Month</label>
        <input id="planner-month" name="month" type="month" value="{{ $month }}" required>
        <label for="planner-team">Team</label>
        <div class="select-wrap">
            <select id="planner-team" name="team" required>
                @foreach($teams as $team)
                    <option value="{{ $team->id }}" @selected($teamId === $team->id)>{{ $team->name }} ({{ strtoupper($team->policy_type) }})</option>
                @endforeach
            </select>
        </div>
        <button class="button button-primary" type="submit">View</button>
    </form>
</div>

<section class="panel planner-panel" aria-label="Monthly shift matrix">
    <div class="planner-panel-top">
        <div>
            <h2>{{ $currentTeam?->name ?? 'Select a team' }}</h2>
            <span>{{ $employees->count() }} employee(s) · {{ $start->daysInMonth }} days · {{ $currentTeam?->policyLabel() ?? 'No team selected' }}</span>
        </div>
        <div class="planner-hint">Scroll horizontally to view the full month <span aria-hidden="true">↔</span></div>
    </div>
    <div class="planner-scroll" tabindex="0" aria-label="Scroll the monthly roster horizontally">
        <table class="planner-table">
            <thead>
                <tr>
                    <th class="planner-person-col" scope="col">Employee</th>
                    @foreach($days as $day)
                        @php $date = $start->addDays($day - 1); @endphp
                        <th scope="col" class="planner-day {{ $date->isWeekend() ? 'weekend' : '' }}">
                            <span>{{ $date->format('D') }}</span>
                            <strong>{{ $day }}</strong>
                        </th>
                    @endforeach
                    <th class="planner-total-col" scope="col">Shifts</th>
                    <th class="planner-total-col" scope="col">Hours</th>
                    @if($canManage)<th class="planner-action-col" scope="col">Bulk</th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse($employees as $employee)
                    <tr>
                        <th class="planner-person-col planner-person" scope="row">
                            <strong>{{ $employee->full_name }}</strong>
                            <span>{{ $employee->employee_number }}</span>
                        </th>
                        @foreach($days as $day)
                            @php
                                $date = $start->addDays($day - 1)->toDateString();
                                $entry = $calendar[$employee->id.'|'.$date] ?? null;
                                $assignment = $entry['assignment'] ?? null;
                                $scheduled = $assignment && $assignment->status === \App\Models\ShiftAssignment::SCHEDULED;
                                $mark = $entry['mark'] ?? null;
                                $code = $scheduled ? ($assignment->shiftTemplate?->code ?? 'SHIFT') : ($mark ? strtoupper($mark) : '—');
                                $tone = match(strtoupper($code)) {
                                    'A1' => 'tone-a1', 'A2' => 'tone-a2', 'B1' => 'tone-b1',
                                    'C1' => 'tone-c1', 'OFF' => 'tone-off', 'ONCALL' => 'tone-oncall',
                                    default => $scheduled ? 'tone-other' : 'tone-empty'
                                };
                                $selectValue = $scheduled ? 'SHIFT_'.$assignment->shift_template_id : ($mark ? strtoupper($mark) : 'CLEAR');
                                $editable = $canManage && $date >= now('Asia/Jakarta')->toDateString();
                            @endphp
                            <td class="planner-cell">
                                @if($editable)
                                    <button type="button" class="planner-slot {{ $tone }}"
                                        data-roster-cell
                                        data-employee="{{ $employee->id }}"
                                        data-name="{{ $employee->full_name }}"
                                        data-date="{{ $date }}"
                                        data-code="{{ $selectValue }}"
                                        data-worksite="{{ $scheduled ? $assignment->worksite_id : '' }}"
                                        title="{{ $employee->full_name }} · {{ $date }} · {{ $code }}"
                                        aria-label="Edit {{ $employee->full_name }} on {{ $date }}: {{ $code }}">
                                        {{ $code }}
                                    </button>
                                @else
                                    <span class="planner-slot planner-readonly {{ $tone }}" title="{{ $date }} · {{ $code }}">{{ $code }}</span>
                                @endif
                            </td>
                        @endforeach
                        <td class="planner-result">{{ $totals[$employee->id]['shifts'] ?? 0 }}</td>
                        <td class="planner-result">{{ number_format(($totals[$employee->id]['minutes'] ?? 0) / 60, ($totals[$employee->id]['minutes'] ?? 0) % 60 ? 1 : 0) }}</td>
                        @if($canManage)
                            <td class="planner-action-cell">
                                <button type="button" class="button button-outline planner-fill" data-bulk-fill
                                    data-employee="{{ $employee->id }}" data-name="{{ $employee->full_name }}">Fill range</button>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $start->daysInMonth + ($canManage ? 4 : 3) }}" class="table-empty">
                        No active employees in this team. Assign a team in Employees or choose another team.
                    </td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <th class="planner-person-col" scope="row">Daily coverage</th>
                    @foreach($days as $day)
                        @php $date = $start->addDays($day - 1)->toDateString(); @endphp
                        <td class="planner-coverage">{{ $coverage[$date] ?? 0 }}</td>
                    @endforeach
                    <td class="planner-result">{{ array_sum(array_column($totals, 'shifts')) }}</td>
                    <td class="planner-result">{{ number_format(array_sum(array_column($totals, 'minutes')) / 60, 1) }}</td>
                    @if($canManage)<td></td>@endif
                </tr>
            </tfoot>
        </table>
    </div>
</section>

<section class="planner-legend panel" aria-label="Shift code legend">
    <h2>Shift legend</h2>
    <div class="planner-legend-items">
        @forelse($templates as $template)
            @php
                $tone = match(strtoupper($template->code)) {
                    'A1'=>'tone-a1', 'A2'=>'tone-a2', 'B1'=>'tone-b1', 'C1'=>'tone-c1',
                    default=>'tone-other',
                };
            @endphp
            <span class="planner-legend-item"><span class="planner-legend-code {{ $tone }}">{{ $template->code }}</span>
            {{ substr($template->start_time,0,5) }}–{{ substr($template->end_time,0,5) }}</span>
        @empty
            <span class="roster-subtitle">No shift templates. Create your A1/A2/B1/C1 codes in Shift Templates first.</span>
        @endforelse
        <span class="planner-legend-item"><span class="planner-legend-code tone-off">OFF</span> Day off · 0h</span>
        <span class="planner-legend-item"><span class="planner-legend-code tone-oncall">ONCALL</span> On-call label · 0h</span>
    </div>
    <p class="roster-subtitle">ONCALL and OFF are roster labels, not attendance punches. Existing assignment cancellations and changes remain in the audit trail. Past dates and days with attendance evidence are protected.</p>
</section>

@if($canManage)
<dialog id="roster-dialog" class="planner-dialog" aria-labelledby="roster-dialog-title">
    <form method="POST" action="{{ route('roster-planner.save') }}" id="roster-form">
        @csrf
        <input type="hidden" name="employee_id" id="roster-employee-id">
        <input type="hidden" name="work_date" id="roster-work-date">
        <input type="hidden" name="month" value="{{ $month }}">
        <input type="hidden" name="team" value="{{ $teamId }}">
        <div class="planner-dialog-heading">
            <div>
                <h2 id="roster-dialog-title">Set shift</h2>
                <p id="roster-person-label"></p>
            </div>
            <button type="button" class="planner-dialog-close" id="roster-dialog-close" aria-label="Close">×</button>
        </div>
        <div id="roster-range-fields" class="planner-range-fields" hidden>
            <div class="field">
                <label for="roster-date-from">From date</label>
                <input type="date" id="roster-date-from" name="date_from" min="{{ $start->toDateString() }}" max="{{ $end->toDateString() }}" disabled>
            </div>
            <div class="field">
                <label for="roster-date-to">To date</label>
                <input type="date" id="roster-date-to" name="date_to" min="{{ $start->toDateString() }}" max="{{ $end->toDateString() }}" disabled>
            </div>
        </div>
        <div class="field">
            <label for="roster-code">Shift code</label>
            <div class="select-wrap">
                <select id="roster-code" name="code" required>
                    <option value="CLEAR">— Clear / No shift —</option>
                    @foreach($templates as $template)
                        <option value="SHIFT_{{ $template->id }}">{{ $template->code }} · {{ $template->name }} ({{ substr($template->start_time,0,5) }}–{{ substr($template->end_time,0,5) }})</option>
                    @endforeach
                    <option value="OFF">OFF · Day off</option>
                    <option value="ONCALL">ONCALL · On-call / backup</option>
                </select>
            </div>
        </div>
        @if($currentTeam?->policy_type === 'ms')
        <div class="field" id="roster-site-field">
            <label for="roster-site">Worksite (required for MS shift)</label>
            <div class="select-wrap">
                <select name="worksite_id" id="roster-site">
                    <option value="">Select worksite</option>
                    @foreach($worksites as $worksite)
                        <option value="{{ $worksite->id }}">{{ $worksite->name }} ({{ $worksite->timezone }})</option>
                    @endforeach
                </select>
            </div>
        </div>
        @endif
        <p class="roster-subtitle">Saving immediately updates the roster, validates overnight overlaps and writes an audit record.</p>
        <div class="form-actions">
            <button class="button button-outline" type="button" id="roster-dialog-cancel">Cancel</button>
            <button class="button button-primary" type="submit">Save Roster</button>
        </div>
    </form>
</dialog>
<script>
(() => {
    const dialog = document.getElementById('roster-dialog');
    const form = document.getElementById('roster-form');
    const code = document.getElementById('roster-code');
    const employee = document.getElementById('roster-employee-id');
    const workDate = document.getElementById('roster-work-date');
    const person = document.getElementById('roster-person-label');
    const site = document.getElementById('roster-site');
    const siteField = document.getElementById('roster-site-field');
    const rangeFields = document.getElementById('roster-range-fields');
    const from = document.getElementById('roster-date-from');
    const to = document.getElementById('roster-date-to');
    const ms = @json($currentTeam?->policy_type === 'ms');
    const dayUrl = @json(route('roster-planner.save'));
    const rangeUrl = @json(route('roster-planner.range'));
    const earliestDate = @json(max(now('Asia/Jakarta')->toDateString(), $start->toDateString()));

    function updateSite() {
        if (!site) return;
        const shift = code.value.startsWith('SHIFT_');
        site.required = ms && shift;
        site.disabled = !shift;
        siteField.hidden = !shift;
    }
    function show(employeeId, name, date, currentCode, worksiteId, bulk) {
        employee.value = employeeId;
        person.textContent = name + (bulk ? ' · Fill date range' : ' · ' + date);
        const knownCode = [...code.options].some(option => option.value === currentCode);
        code.value = knownCode ? currentCode : 'CLEAR';
        if (site) site.value = worksiteId || '';
        form.action = bulk ? rangeUrl : dayUrl;
        rangeFields.hidden = !bulk;
        from.disabled = !bulk;
        to.disabled = !bulk;
        workDate.disabled = bulk;
        if (bulk) {
            from.min = earliestDate;
            to.min = earliestDate;
            from.value = earliestDate <= @json($end->toDateString()) ? earliestDate : @json($end->toDateString());
            to.value = from.value;
            workDate.value = '';
        } else {
            workDate.value = date;
        }
        updateSite();
        dialog.showModal();
        code.focus();
    }
    document.querySelectorAll('[data-roster-cell]').forEach(cell => {
        cell.addEventListener('click', () => show(
            cell.dataset.employee, cell.dataset.name, cell.dataset.date,
            cell.dataset.code, cell.dataset.worksite, false
        ));
    });
    document.querySelectorAll('[data-bulk-fill]').forEach(button => {
        button.addEventListener('click', () => show(
            button.dataset.employee, button.dataset.name, '', 'CLEAR', '', true
        ));
    });
    code.addEventListener('change', updateSite);
    document.getElementById('roster-dialog-close').addEventListener('click', () => dialog.close());
    document.getElementById('roster-dialog-cancel').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
})();
</script>
@endif
@endsection
