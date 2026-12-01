@extends('layouts.app')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}?v=3">
<header class="page-header"><h1>{{ $title }}</h1></header>
@include('workflows.alerts')
<div class="wf-toolbar">
    <nav class="wf-actions" aria-label="Task inbox views">
        <a class="button {{ !$history ? 'button-primary' : 'button-outline' }}" href="{{ route($taskRoute) }}">Pending tasks · {{ array_sum($counts) }}</a>
        @if(!$personal)
            <a class="button {{ $history ? 'button-primary' : 'button-outline' }}" href="{{ route($taskRoute, ['tab'=>'history']) }}">History</a>
        @endif
    </nav>
    <form method="GET" class="field" onchange="this.requestSubmit()">
        <input type="hidden" name="tab" value="{{ $history ? 'history' : 'pending' }}">
        <label for="approval-kind" class="visually-hidden">Task type</label>
        <select id="approval-kind" name="kind">
            <option value="">All tasks</option>
            @if(!$personal)<option value="leave" @selected(request('kind')==='leave')>Leave · {{ $counts['leave'] }}</option>@endif
            @if(!$history && isset($counts['attendance']))<option value="attendance" @selected(request('kind')==='attendance')>Attendance · {{ $counts['attendance'] }}</option>@endif
            <option value="timesheet" @selected(request('kind')==='timesheet')>Weekly timesheets · {{ $counts['timesheet'] }}</option>
            <option value="changes" @selected(request('kind')==='changes')>With attendance changes</option>
            @if(!$history && in_array(auth()->user()->role, ['hr_admin','executive'], true))
                <option value="payroll" @selected(request('kind')==='payroll')>Payroll · {{ $counts['payroll'] }}</option>
            @endif
        </select>
        <noscript><button class="button button-outline">View</button></noscript>
    </form>
</div>
<section class="panel"><div class="table-scroll" tabindex="0" aria-label="Task requests">
<table class="module-table management-table"><thead><tr><th>Employee</th><th>Task</th><th>Period</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($items as $item)
    @php
        $start = $item->kind === 'payroll' ? \Carbon\CarbonImmutable::createFromFormat('!Y-m', $item->starts) : \Carbon\CarbonImmutable::parse($item->starts);
        $end = in_array($item->kind,['attendance','leave']) ? \Carbon\CarbonImmutable::parse($item->ends) : $start->addDays(6);
        $url = match ($item->kind) {
            'attendance' => route('attendance.cases',['case'=>$item->id]),
            'leave' => route('leave.show', $item->id),
            'payroll' => route('payroll.show', $item->id),
            default => route('timesheets.show', [$item->employee_id, $item->team_id, 'week'=>$start->toDateString()]),
        };
    @endphp
    <tr>
        <td><div class="wf-person"><strong>{{ $item->full_name }}</strong><span class="row-secondary">NIK {{ $item->employee_number }}@if($item->team_name) · {{ $item->team_name }}@endif</span></div></td>
        <td><div class="wf-person"><strong>{{ $item->kind === 'leave' ? \App\Models\LeaveRequest::TYPES[$item->detail] : ($item->kind === 'attendance' ? \App\Models\AttendanceCase::KINDS[$item->detail] : ($item->kind === 'payroll' ? 'Payroll' : 'Weekly timesheet')) }}</strong>
            @if(!$history)<span class="row-secondary">{{ $item->action_label }}</span>@endif
            @if($item->changes)<span class="row-secondary">Includes attendance change history</span>@endif
        </div></td>
        <td>{{ $item->kind === 'payroll' ? $start->format('F Y') : $start->format('d M').' – '.$end->format('d M Y') }}</td>
        <td><span class="status {{ in_array($item->status, ['approved','paid']) ? 'status-ok' : '' }}">{{ ucfirst($item->status) }}</span></td>
        <td><a class="button button-outline" href="{{ $url }}">{{ $history ? 'Open record' : 'Open task' }}</a></td>
    </tr>
@empty
    <tr><td colspan="5" class="table-empty">{{ $history ? 'No completed decisions in this scope.' : 'No tasks awaiting your action.' }}</td></tr>
@endforelse
</tbody></table></div></section>
<div class="wf-pagination">{{ $items->links() }}</div>
@endsection
