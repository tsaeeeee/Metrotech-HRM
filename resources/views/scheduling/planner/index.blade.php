@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}?v=3">
<header class="page-header page-header-actions">
    <h1>Schedule</h1>
    <div class="roster-header-actions">
        <a class="button button-outline" href="{{ route('shift-assignments.index') }}">Schedule Details</a>
        <a class="button button-outline" href="{{ route('shift-templates.index') }}">Shift Roster</a>
    </div>
</header>

@if(session('success'))<div class="message success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())
<div class="message error" role="alert"><strong>Nothing was changed.</strong>
<ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

<div class="roster-planner-toolbar">
    <div class="planner-period">
        <a class="button button-outline" aria-label="Previous month" href="{{ route('roster-planner.index', ['month'=>$start->subMonthNoOverflow()->format('Y-m'), 'team'=>$teamId ?: null]) }}">@include('partials.icon', ['name' => 'arrow-left'])</a>
        <strong>{{ $start->format('F Y') }}</strong>
        <a class="button button-outline" aria-label="Next month" href="{{ route('roster-planner.index', ['month'=>$start->addMonthNoOverflow()->format('Y-m'), 'team'=>$teamId ?: null]) }}">@include('partials.icon', ['name' => 'arrow-right'])</a>
    </div>
    <form method="GET" action="{{ route('roster-planner.index') }}" class="roster-planner-filter" onchange="if (this.checkValidity()) this.requestSubmit()">
        <label for="planner-month">Month</label>
        <input id="planner-month" name="month" type="month" value="{{ $month }}" required>
        <label for="planner-team">Team</label>
        <div class="select-wrap">
            <select id="planner-team" name="team">
                    <option value="">All teams</option>
                @foreach($teams as $team)
                    <option value="{{ $team->id }}" @selected($teamId === $team->id)>{{ $team->name }} ({{ strtoupper($team->policy_type) }})</option>
                @endforeach
            </select>
        </div>
        <noscript><button class="button button-primary" type="submit">View</button></noscript>
    </form>
</div>

<section class="panel planner-panel" aria-label="Monthly shift matrix">
    <div class="planner-panel-top">
        <div>
            <h2>{{ $currentTeam?->name ?? 'All teams' }} — {{ $start->format('F Y') }}</h2>
            <span>{{ $employees->count() }} employees</span>
        </div>
        <details class="hrm-inline-help planner-help">
            <summary>@include('partials.icon', ['name' => 'info']) How to edit</summary>
            <p>Click a cell to change its shift. Drag to select dates or use Multi-select on touch devices. Swipe horizontally to view the month.</p>
        </details>
    </div>
    @if($canManage && $employees->isNotEmpty())
    <div class="planner-selection-toolbar" aria-label="Calendar edit tools">
        <div class="planner-toolbar-left">
            @include('partials.icon', ['name' => 'calendar'])
            <span id="planner-selected-label">Select a date to edit</span>
        </div>
        <div class="planner-toolbar-actions">
            <button type="button" class="button button-outline" id="planner-select-mode" aria-pressed="false">Multi-select</button>
            <button type="button" class="button button-outline" id="planner-clear-selection" hidden>Clear selection</button>
            <button type="button" class="button button-primary" id="planner-edit-selection" disabled>Edit selected</button>
        </div>
    </div>
    @endif
    <div class="planner-scroll" tabindex="0" aria-label="Scroll the monthly schedule horizontally">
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

                </tr>
            </thead>
            <tbody>
                @forelse($employees as $employee)
                    <tr>
                        <th class="planner-person-col planner-person" scope="row">
                            <strong>{{ $employee->full_name }}</strong>
                            @if($canManage && isset($mismatches[$employee->id]))
                                <form method="post" action="{{ route('roster-planner.sync', $employee) }}" onsubmit="return confirm('Sync all eligible current and future shifts to the active team?')">
                                    @csrf
                                    <input type="hidden" name="team" value="{{ $employee->currentMembership->team_id }}">
                                    <button class="text-link" type="submit">Sync team</button>
                                </form>
                            @endif
                            <span>{{ $employee->employee_number }} · {{ $employee->currentMembership?->team?->name }}</span>
                        </th>
                        @foreach($days as $day)
                            @php
                                $date = $start->addDays($day - 1)->toDateString();
                                $entry = $calendar[$employee->id.'|'.$date] ?? null;
                                $assignment = $entry['assignment'] ?? null;
                                $scheduled = $assignment && $assignment->status === \App\Models\ShiftAssignment::SCHEDULED;
                                $mark = $entry['mark'] ?? null;
                                $leave = $entry['leave'] ?? null;
                                $code = $leave ? 'LEAVE' : ($scheduled ? ($assignment->shiftTemplate?->code ?? 'SHIFT') : ($mark ? strtoupper($mark) : '—'));
                                $tone = match(strtoupper($code)) {
                                    'A1' => 'tone-a1', 'A2' => 'tone-a2', 'B1' => 'tone-b1',
                                    'LEAVE' => 'tone-leave', 'C1' => 'tone-c1', 'OFF' => 'tone-off', 'ONCALL' => 'tone-oncall',
                                    default => $scheduled ? 'tone-other' : 'tone-empty'
                                };
                                $selectValue = $scheduled ? 'SHIFT_'.$assignment->shift_template_id : ($mark ? strtoupper($mark) : 'CLEAR');
                                $editable = !$leave && $canManage && $date >= now('Asia/Jakarta')->toDateString();
                            @endphp
                            <td class="planner-cell">
                                @if($editable)
                                    <button type="button" class="planner-slot {{ $tone }}"
                                        data-roster-cell
                                        data-employee="{{ $employee->id }}"
                                        data-team="{{ $employee->currentMembership?->team_id }}"
                                        data-policy="{{ $employee->currentMembership?->team?->policy_type }}"
                                        data-name="{{ $employee->full_name }}"
                                        data-date="{{ $date }}"
                                        data-row="{{ $loop->parent->index }}"
                                        data-col="{{ $day - 1 }}"
                                        aria-pressed="false"
                                        data-code="{{ $selectValue }}"
                                        data-worksite="{{ $scheduled ? $assignment->worksite_id : '' }}"
                                        title="{{ $employee->full_name }} · {{ $date }} · {{ $code }}"
                                        aria-label="Edit {{ $employee->full_name }} on {{ $date }}: {{ $code }}">
                                        {{ $code }}
                                    </button>
                                @elseif($leave)
                                    <a class="planner-slot planner-readonly tone-leave" href="{{ route('leave.show', $leave) }}" title="{{ \App\Models\LeaveRequest::TYPES[$leave->type] }}">LEAVE</a>
                                @else
                                    <span class="planner-slot planner-readonly {{ $tone }}" title="{{ $date }} · {{ $code }}">{{ $code }}</span>
                                @endif
                            </td>
                        @endforeach
                        <td class="planner-result">{{ $totals[$employee->id]['shifts'] ?? 0 }}</td>
                        <td class="planner-result">{{ number_format(($totals[$employee->id]['minutes'] ?? 0) / 60, ($totals[$employee->id]['minutes'] ?? 0) % 60 ? 1 : 0) }}</td>

                    </tr>
                @empty
                    <tr><td colspan="{{ $start->daysInMonth + 3 }}" class="table-empty">
                        No active employees with a team.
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
            <span class="roster-subtitle">No shift roster entries. Create your A1/A2/B1/C1 codes in Shift Roster first.</span>
        @endforelse
        <span class="planner-legend-item"><span class="planner-legend-code tone-leave">LEAVE</span> Approved leave · 0h</span>
        <span class="planner-legend-item"><span class="planner-legend-code tone-off">OFF</span> Day off · 0h</span>
        <span class="planner-legend-item"><span class="planner-legend-code tone-oncall">ONCALL</span> On-call label · 0h</span>
    </div>
    <details class="hrm-inline-help planner-policy">
        <summary>@include('partials.icon', ['name' => 'info']) Scheduling rules</summary>
        <p>OFF and ONCALL are roster labels, not attendance. Clear cancels a shift but retains its history. Past dates and shifts with attendance evidence cannot be changed.</p>
    </details>
</section>

@if($canManage && $employees->isNotEmpty())
<dialog id="roster-dialog" class="planner-dialog" aria-labelledby="roster-dialog-title">
    <form method="POST" action="{{ route('roster-planner.cells') }}" id="roster-form">
        @csrf
        <div id="planner-cells-inputs"></div>
        <input type="hidden" name="month" value="{{ $month }}">
        <input type="hidden" name="team" value="{{ $teamId ?: '' }}">
        <div class="planner-dialog-heading">
            <div>
                <h2 id="roster-dialog-title">Edit Schedule</h2>
                <p id="roster-person-label" aria-live="polite"></p>
            </div>
            <button type="button" class="planner-dialog-close" id="roster-dialog-close" aria-label="Close">×</button>
        </div>
        <div class="field">
            <label for="roster-code">Assign shift code</label>
            <div class="select-wrap">
                <select id="roster-code" name="code" required>
                    <option value="CLEAR">Clear — remove shift / day mark</option>
                    @foreach($templates as $template)
                        <option value="SHIFT_{{ $template->id }}">{{ $template->code }} · {{ $template->name }} ({{ substr($template->start_time,0,5) }}–{{ substr($template->end_time,0,5) }})</option>
                    @endforeach
                    <option value="OFF">OFF · Day off</option>
                    <option value="ONCALL">ONCALL · On-call / backup</option>
                </select>
            </div>
        </div>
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
        <details class="hrm-inline-help planner-dialog-help" id="planner-save-hint">
            <summary>@include('partials.icon', ['name' => 'info']) Validation rules</summary>
            <p>Only selected cells are updated. Changes are saved together after worksite, overlap, and attendance checks.</p>
        </details>
        <div class="form-actions">
            <button class="button button-outline" type="button" id="roster-dialog-cancel">Cancel</button>
            <button class="button button-primary" type="submit" id="roster-submit">Save schedule</button>
        </div>
    </form>
</dialog>
<script>
(() => {
    'use strict';
    const dialog = document.getElementById('roster-dialog');
    const form = document.getElementById('roster-form');
    const code = document.getElementById('roster-code');
    const site = document.getElementById('roster-site');
    const siteField = document.getElementById('roster-site-field');
    const cellInputBox = document.getElementById('planner-cells-inputs');
    const label = document.getElementById('roster-person-label');
    const selectMode = document.getElementById('planner-select-mode');
    const clearSelectionButton = document.getElementById('planner-clear-selection');
    const editSelectedButton = document.getElementById('planner-edit-selection');
    const selectedLabel = document.getElementById('planner-selected-label');
    const slots = Array.from(document.querySelectorAll('[data-roster-cell]'));
    const byKey = new Map(slots.map(slot => [slot.dataset.employee + '|' + slot.dataset.date, slot]));
    const selected = new Set();
    let ms = false;
    let selectMultiple = false;
    let drag = null;
    let lastAnchor = null;
    let mouseMoved = false;

    function key(cell) {
        return cell.dataset.employee + '|' + cell.dataset.date;
    }
    function selectedCells() {
        return [...selected].map(k => byKey.get(k)).filter(Boolean);
    }
    function paintSelection() {
        slots.forEach(cell => {
            const on = selected.has(key(cell));
            cell.classList.toggle('planner-selected', on);
            cell.setAttribute('aria-pressed', String(on));
        });
        const n = selected.size;
        selectedLabel.textContent = n
            ? n + (n === 1 ? ' cell selected' : ' cells selected') + ' · Choose Edit selected'
            : 'Select a date to edit';
        editSelectedButton.disabled = n === 0;
        clearSelectionButton.hidden = n === 0;
    }
    function selectOne(cell) {
        selected.clear();
        selected.add(key(cell));
        lastAnchor = cell;
        paintSelection();
    }
    function rectangle(a, b) {
        selected.clear();
        const loRow = Math.min(+a.dataset.row, +b.dataset.row);
        const hiRow = Math.max(+a.dataset.row, +b.dataset.row);
        const loCol = Math.min(+a.dataset.col, +b.dataset.col);
        const hiCol = Math.max(+a.dataset.col, +b.dataset.col);
        slots.forEach(cell => {
            const row = +cell.dataset.row;
            const col = +cell.dataset.col;
            if (row >= loRow && row <= hiRow && col >= loCol && col <= hiCol) {
                selected.add(key(cell));
            }
        });
        paintSelection();
    }
    function toggleCell(cell) {
        const id = key(cell);
        if (selected.has(id)) selected.delete(id); else selected.add(id);
        lastAnchor = cell;
        paintSelection();
    }
    function updateSite() {
        if (!site) return;
        const isShift = code.value.startsWith('SHIFT_');
        site.disabled = !isShift || !ms;
        site.required = ms && isShift;
        siteField.hidden = !isShift || !ms;
    }
    function makeHidden(fieldName, value) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = fieldName;
        input.value = value;
        cellInputBox.appendChild(input);
    }
    function showEditor(preferredCode) {
        const cells = selectedCells();
        if (!cells.length) return;
        ms = cells.some(cell => cell.dataset.policy === 'ms');
        cellInputBox.replaceChildren();
        cells.forEach((cell, i) => {
            makeHidden('cells[' + i + '][employee_id]', cell.dataset.employee);
            makeHidden('cells[' + i + '][work_date]', cell.dataset.date);
            makeHidden('cells[' + i + '][team]', cell.dataset.team);
        });
        if (cells.length === 1) {
            label.textContent = cells[0].dataset.name + ' · ' + cells[0].dataset.date;
        } else {
            const names = new Set(cells.map(cell => cell.dataset.name));
            label.textContent = cells.length + ' dates/cells · ' + names.size + ' employee(s)';
        }
        const initialCode = preferredCode || (cells.length === 1 ? cells[0].dataset.code : 'CLEAR');
        code.value = [...code.options].some(o => o.value === initialCode) ? initialCode : 'CLEAR';
        if (site) {
            const sites = new Set(cells.map(cell => cell.dataset.worksite).filter(Boolean));
            site.value = sites.size === 1 ? [...sites][0] : '';
        }
        updateSite();
        dialog.showModal();
        code.focus();
    }

    slots.forEach(cell => {
        cell.addEventListener('pointerdown', e => {
            if (e.button !== 0) return;
            if (e.shiftKey && lastAnchor) {
                rectangle(lastAnchor, cell);
                drag = { onlySelect:true };
                return;
            }
            if (e.ctrlKey || e.metaKey || selectMultiple) {
                toggleCell(cell);
                drag = { onlySelect:true };
                return;
            }
            selectOne(cell);
            drag = { anchor:cell, onlySelect:false };
            mouseMoved = false;
            // Prevent native text selection during desktop drag, not touch scrolling.
            if (e.pointerType === 'mouse') e.preventDefault();
        });
        cell.addEventListener('pointerenter', e => {
            if (!drag || drag.onlySelect || !drag.anchor || !(e.buttons & 1)) return;
            mouseMoved = true;
            rectangle(drag.anchor, cell);
        });
        cell.addEventListener('keydown', e => {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            e.preventDefault();
            if (e.shiftKey && lastAnchor) {
                rectangle(lastAnchor, cell);
                return;
            }
            if (selectMultiple || e.ctrlKey || e.metaKey) {
                toggleCell(cell);
                return;
            }
            selectOne(cell);
            showEditor();
        });
    });
    document.addEventListener('pointerup', () => {
        if (!drag) return;
        const wasOnlySelecting = drag.onlySelect;
        drag = null;
        if (!wasOnlySelecting && !selectMultiple && selected.size) showEditor();
    });
    document.addEventListener('pointercancel', () => { drag = null; });
    selectMode.addEventListener('click', () => {
        selectMultiple = !selectMultiple;
        selectMode.setAttribute('aria-pressed', String(selectMultiple));
        selectMode.textContent = selectMultiple ? 'Multi-select ON' : 'Multi-select';
        selectMode.classList.toggle('planner-select-active', selectMultiple);
        paintSelection();
    });
    clearSelectionButton.addEventListener('click', () => {
        selected.clear();
        lastAnchor = null;
        paintSelection();
    });
    editSelectedButton.addEventListener('click', () => showEditor());
    code.addEventListener('change', updateSite);
    document.getElementById('roster-dialog-close').addEventListener('click', () => dialog.close());
    document.getElementById('roster-dialog-cancel').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
})();
</script>
@endif
@endsection

