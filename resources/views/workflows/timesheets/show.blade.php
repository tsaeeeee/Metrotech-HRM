@extends('layouts.app')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}?v=3">
<header class="page-header page-header-actions"><h1>{{ $employee->full_name }}</h1><a class="button button-outline" href="{{ auth()->user()->hasRole('executive') ? route('approvals.index') : route('timesheets.index', ['week'=>$week->toDateString()]) }}">{{ auth()->user()->hasRole('executive') ? 'Task Review' : 'Timesheets' }}</a></header>
@include('workflows.alerts')
@php
    $status = $sheet?->status ?? 'unsubmitted';
    $canReturn = ($reviewer && in_array($status, ['unsubmitted','submitted','returned','reopened'])) || ($owner && $status === 'pending');
    $latestCorrections = $sheet?->corrections->where('return_version', $sheet->correction_cycle ?? $sheet->version)->keyBy(fn($c) => $c->work_date->toDateString()) ?? collect();
@endphp
<p class="wf-flow">Employee <span aria-hidden="true">→</span> {{ config('company_policy.enabled') ? 'Team Leader' : 'Team Lead / HR' }} <span aria-hidden="true">→</span> {{ config('company_policy.enabled') ? 'Group Leader' : 'Executive' }}</p>
<div class="wf-toolbar"><strong>{{ $week->format('d M') }} – {{ $week->addDays(6)->format('d M Y') }} · {{ $team->name }}</strong><span class="status {{ $status === 'approved' ? 'status-ok' : '' }}">{{ ucfirst($status) }}</span></div>
@if(!$summary['ready'])<div class="message warning">Week open until {{ $summary['ready_at']->setTimezone('Asia/Jakarta')->format('d M H:i') }} WIB.</div>@endif
@if($sheet && $sheet->source_hash !== $summary['hash'])<div class="message warning">Source records changed since the last review. Review the current records before resubmitting.</div>@endif
<div class="wf-stats">
    <div><span>Planned</span><strong>{{ number_format(collect($rows)->sum('planned_minutes') / 60, 1) }}h</strong></div>
    <div><span>Recorded</span><strong>{{ number_format(collect($rows)->sum('minutes') / 60, 1) }}h</strong></div>
    <div><span>Reviewed</span><strong>{{ number_format(collect($rows)->sum(fn($r) => $r['correction']['minutes'] ?? $r['minutes']) / 60, 1) }}h</strong></div>
</div>
<section class="panel"><div class="table-scroll" tabindex="0" aria-label="Daily timesheet records">
<table class="module-table management-table wf-table"><thead><tr>@if($canReturn)<th>Return</th>@endif<th>Date</th><th>Roster</th><th>Recorded</th><th>Hours</th><th>Review</th></tr></thead><tbody>
@foreach($rows as $row)
<tr>
@if($canReturn)<td>@if($row['shift_id'])<input type="checkbox" form="week-action" name="dates[]" value="{{ $row['date'] }}" aria-label="Return {{ $row['date'] }}" @checked(in_array($row['date'], old('dates', [])))>@endif</td>@endif
<td><strong>{{ \Carbon\CarbonImmutable::parse($row['date'])->format('D, d M') }}</strong></td>
<td>{{ $row['shift'] ?? $row['label'] }}@if($row['starts_at'])<span class="row-secondary">{{ \Carbon\CarbonImmutable::parse($row['starts_at'])->setTimezone($row['timezone'])->format('H:i') }}–{{ \Carbon\CarbonImmutable::parse($row['ends_at'])->setTimezone($row['timezone'])->format('d M H:i') }}</span><span class="row-secondary">{{ $row['site'] ?? 'Mobile' }} · {{ $row['timezone'] }}</span>@endif</td>
<td>{{ $row['in'] ? \Carbon\CarbonImmutable::parse($row['in'])->setTimezone($row['timezone'])->format('d M H:i') : '—' }}<span class="row-secondary">{{ $row['out'] ? \Carbon\CarbonImmutable::parse($row['out'])->setTimezone($row['timezone'])->format('d M H:i') : '—' }}</span>
@if($row['punches'])<details class="wf-proof"><summary>Evidence</summary>@foreach($row['punches'] as $punch)<div><a href="{{ route('attendance.evidence', $punch['id']) }}" target="_blank" rel="noopener">{{ ucfirst($punch['type']) }} photo</a><span class="row-secondary">{{ $punch['latitude'] }}, {{ $punch['longitude'] }} · ±{{ $punch['accuracy_m'] }}m</span></div>@endforeach</details>@endif</td>
<td>{{ number_format($row['minutes'] / 60, 1) }}h</td>
<td>@if(isset($row['correction']))<span class="status status-ok">{{ $row['correction']['in'] ? 'Corrected' : 'Exception reviewed' }}</span><span class="row-secondary">{{ $row['correction']['reason'] }}</span>
@if($row['correction']['in'])<span class="row-secondary">{{ \Carbon\CarbonImmutable::parse($row['correction']['in'])->setTimezone($row['timezone'])->format('d M H:i') }} → {{ \Carbon\CarbonImmutable::parse($row['correction']['out'])->setTimezone($row['timezone'])->format('d M H:i') }} · {{ number_format($row['correction']['minutes'] / 60, 1) }}h</span>@endif
@elseif($row['flags'])<span class="wf-warning">{{ implode(' · ', $row['flags']) }}</span>@else<span class="status {{ $row['shift_id'] || $row['leave_id'] ? 'status-ok' : '' }}">{{ $row['shift_id'] ? 'Clear' : $row['label'] }}</span>@endif
@if(isset($row['correction']) && $row['flags'])<span class="row-secondary">Original: {{ implode(' · ', $row['flags']) }}</span>@endif
</td></tr>
@endforeach
</tbody></table></div></section>
@if($sheet && $sheet->returned_dates)
<section class="panel wf-card"><h2>Returned dates</h2>
@foreach($sheet->returned_dates as $date)
@php $row = collect($rows)->firstWhere('date', $date); $proposal = $latestCorrections->get($date); @endphp
<div class="wf-correction"><strong>{{ \Carbon\CarbonImmutable::parse($date)->format('D, d M') }} · {{ $row['timezone'] }}</strong>
@if($proposal)<p>{{ $proposal->reason }}</p><span class="row-secondary">Proposed by {{ $proposal->actor?->name }}@if($proposal->proposed_in_utc) · {{ $proposal->proposed_in_utc->setTimezone($row['timezone'])->format('d M H:i') }} → {{ $proposal->proposed_out_utc->setTimezone($row['timezone'])->format('d M H:i') }}@else · Keep recorded hours @endif</span>@else<span class="row-secondary">Awaiting explanation</span>@endif
@if($canCorrect && $status === 'returned')<details @if(!$proposal) open @endif><summary>{{ $proposal ? 'Revise correction' : 'Add correction' }}</summary>
<form method="POST" action="{{ route('timesheets.correct', $sheet) }}" class="wf-form">@csrf
<input type="hidden" name="version" value="{{ $sheet->version }}"><input type="hidden" name="work_date" value="{{ $date }}">
<div class="field"><label for="reason-{{ $date }}">Explanation</label><textarea id="reason-{{ $date }}" name="reason" required minlength="3" maxlength="2000">{{ old('work_date') === $date ? old('reason') : '' }}</textarea></div>
<details><summary>Correct times (optional)</summary><p class="row-secondary">Leave blank to keep recorded hours. Use the next date for overnight clock out.</p><div class="form-grid">
<div class="field"><label for="in-{{ $date }}">Clock in · {{ $row['timezone'] }}</label><input id="in-{{ $date }}" type="datetime-local" name="proposed_in"></div>
<div class="field"><label for="out-{{ $date }}">Clock out · {{ $row['timezone'] }}</label><input id="out-{{ $date }}" type="datetime-local" name="proposed_out"></div>
</div></details><button class="button button-primary">Send correction</button></form></details>@endif
</div>@endforeach
</section>
@endif
@if($own && in_array($status,['unsubmitted','returned','reopened'],true))
<section class="panel wf-card">
<div class="wf-toolbar"><strong>My weekly submission</strong><form method="POST" action="{{ route('timesheets.transition',[$employee,$team]) }}">@csrf
<input type="hidden" name="week" value="{{ $week->toDateString() }}"><input type="hidden" name="version" value="{{ $sheet?->version ?? 0 }}"><input type="hidden" name="correction_revision" value="{{ $sheet?->corrections->max('id') ?? 0 }}"><input type="hidden" name="source_hash" value="{{ $summary['hash'] }}"><button class="button button-primary" name="action" value="send_review" @disabled(!$summary['ready'])>Submit week for review</button></form></div>
<details class="wf-correction" @if(old('action')==='request_change') open @endif><summary>Request an attendance change</summary>
<form method="POST" action="{{ route('timesheets.transition',[$employee,$team]) }}" class="wf-form">@csrf
<input type="hidden" name="action" value="request_change"><input type="hidden" name="week" value="{{ $week->toDateString() }}"><input type="hidden" name="version" value="{{ $sheet?->version ?? 0 }}"><input type="hidden" name="correction_revision" value="{{ $sheet?->corrections->max('id') ?? 0 }}"><input type="hidden" name="source_hash" value="{{ $summary['hash'] }}">
<div class="field"><label for="change-date">Shift date</label><select id="change-date" name="work_date" required>
@foreach($rows as $row)
    @if($row['shift_id'])
        <option value="{{ $row['date'] }}" @selected(old('work_date')===$row['date'])>{{ \Carbon\CarbonImmutable::parse($row['date'])->format('D, d M') }} · {{ $row['timezone'] }}</option>
    @endif
@endforeach
</select></div>
<div class="field"><label for="change-reason">Reason</label><textarea id="change-reason" name="reason" required minlength="3" maxlength="2000">{{ old('action')==='request_change' ? old('reason') : '' }}</textarea></div>
<div class="form-grid"><div class="field"><label for="change-in">Proposed clock in (optional)</label><input id="change-in" type="datetime-local" name="proposed_in" value="{{ old('proposed_in') }}"></div><div class="field"><label for="change-out">Proposed clock out (optional)</label><input id="change-out" type="datetime-local" name="proposed_out" value="{{ old('proposed_out') }}"></div></div>
<span class="row-secondary">Use the shift timezone. Leave both times blank to explain the recorded hours.</span><button class="button button-outline" @disabled(!$summary['ready'])>Save change request</button></form></details></section>
@endif
@if(($reviewer && in_array($status, ['unsubmitted','submitted','returned','reopened'])) || ($owner && in_array($status, ['pending','approved'])))
<form method="POST" action="{{ route('timesheets.transition', [$employee, $team]) }}" id="week-action" class="panel wf-card wf-form">@csrf
<input type="hidden" name="week" value="{{ $week->toDateString() }}"><input type="hidden" name="version" value="{{ $sheet?->version ?? 0 }}">
<input type="hidden" name="correction_revision" value="{{ $sheet?->corrections->max('id') ?? 0 }}"><input type="hidden" name="source_hash" value="{{ $summary['hash'] }}">
<div class="field"><label for="review-note">Review note</label><textarea id="review-note" name="note" maxlength="2000" placeholder="Required for returns, correction reviews and reopening">{{ old('note') }}</textarea></div>
<div class="wf-actions">
@if($reviewer && $status !== 'approved')<button name="action" value="submit" class="button button-primary" @disabled(!$summary['ready'])>Reviewed · Send to {{ config('company_policy.enabled') ? 'Group Leader' : 'Executive' }}</button>@endif
@if($owner && $status === 'pending')<button name="action" value="approve" class="button button-primary">Approve week</button>@endif
@if($canReturn)<button name="action" value="return" class="button button-outline" @disabled(!$summary['ready'])>Return selected dates</button>@endif
@if($owner && $status === 'approved')<button name="action" value="reopen" class="button button-outline">Reopen week</button>@endif
</div></form>
@endif
@if($sheet)
@if($sheet->corrections->isNotEmpty())<details class="panel wf-history"><summary>Correction history · {{ $sheet->corrections->count() }}</summary>
@foreach($sheet->corrections as $correction)<div class="wf-event"><strong>{{ $correction->work_date->format('d M') }}</strong> · {{ $correction->actor?->name }}<time>{{ $correction->created_at->setTimezone('Asia/Jakarta')->format('d M H:i') }} WIB</time><p>{{ $correction->reason }}</p>@if($correction->proposed_in_utc)<span class="row-secondary">{{ $correction->proposed_in_utc->format('Y-m-d H:i') }} → {{ $correction->proposed_out_utc->format('Y-m-d H:i') }} UTC</span>@endif</div>@endforeach
</details>@endif
@include('workflows.history', ['events'=>$sheet->events])
@endif
@endsection
