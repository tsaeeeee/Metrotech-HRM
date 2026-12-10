@extends('layouts.app')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}?v=7">
<header class="page-header"><h1>{{ $title }}</h1></header>
@include('workflows.alerts')
<div class="wf-toolbar wf-task-toolbar">
    <nav class="wf-actions wf-task-tabs" aria-label="Task sections">
        <a class="button {{ $tab==='pending' ? 'button-primary' : 'button-outline' }}" href="{{ route($taskRoute,['tab'=>'pending']) }}" @if($tab==='pending') aria-current="page" @endif>Pending Task · {{ array_sum($counts) }}</a>
        <a class="button {{ $tab==='attendance' ? 'button-primary' : 'button-outline' }}" href="{{ route($taskRoute, ['tab'=>'attendance']) }}" @if($tab==='attendance') aria-current="page" @endif>Attendance Request</a>
        @if(!$personal)
            <a class="button {{ $monitor ? 'button-primary' : 'button-outline' }}" href="{{ route($taskRoute,['tab'=>'all']) }}" @if($monitor) aria-current="page" @endif>All requests</a>
            <a class="button {{ $history ? 'button-primary' : 'button-outline' }}" href="{{ route($taskRoute, ['tab'=>'history']) }}" @if($history) aria-current="page" @endif>History</a>
        @endif
    </nav>
    @if($tab !== 'attendance')
    <form method="GET" class="field" data-auto-submit>
        <input type="hidden" name="tab" value="{{ $tab }}">
        <label for="approval-kind" class="visually-hidden">Task type</label>
        <select id="approval-kind" name="kind">
            <option value="">All tasks</option>
            @if(!$personal)<option value="leave" @selected(request('kind')==='leave')>Leave · {{ $counts['leave'] }}</option>@endif
            @if(isset($counts['attendance']))<option value="attendance" @selected(request('kind')==='attendance')>Attendance · {{ $counts['attendance'] }}</option>@endif
            @if(!$personal)
                <option value="payroll" @selected(request('kind')==='payroll')>Payroll · {{ $counts['payroll'] }}</option>
            @endif
        </select>
        <noscript><button class="button button-outline">View</button></noscript>
    </form>
    @endif
</div>
@if($tab === 'attendance')
    @include('attendance.requests-content')
    <script defer src="{{ asset('assets/attendance-requests.js') }}?v=2"></script>
@else
<section class="panel"><div class="table-scroll" tabindex="0" aria-label="Task requests">
<table class="module-table management-table"><thead><tr><th>Employee</th><th>Task</th><th>Period</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($items as $item)
    @php
        $start = $item->kind === 'payroll' ? \Carbon\CarbonImmutable::createFromFormat('!Y-m', $item->starts) : \Carbon\CarbonImmutable::parse($item->starts);
        $end = in_array($item->kind,['attendance','leave']) ? \Carbon\CarbonImmutable::parse($item->ends) : $start->addDays(6);
        $url = match ($item->kind) {
            'attendance' => route($taskRoute,['tab'=>'attendance','case'=>$item->id]),
            'leave' => route('leave.show', $item->id),
            'payroll' => route('payroll.show', $item->id),
        };
    @endphp
    <tr>
        <td><div class="wf-person"><strong>{{ $item->full_name }}</strong><span class="row-secondary">NIK {{ $item->employee_number }}@if($item->team_name) · {{ $item->team_name }}@endif</span></div></td>
        <td><div class="wf-person"><strong>{{ $item->kind === 'leave' ? \App\Models\LeaveRequest::TYPES[$item->detail] : ($item->kind === 'attendance' ? \App\Models\AttendanceCase::KINDS[$item->detail] : 'Payroll') }}</strong>
            @if(!$history && !$monitor)<span class="row-secondary">{{ $item->action_label }}</span>@endif
            @if($item->changes)<span class="row-secondary">Includes attendance change history</span>@endif
        </div></td>
        <td>{{ $item->kind === 'payroll' ? $start->format('F Y') : $start->format('d M').' – '.$end->format('d M Y') }}</td>
        <td><span class="status {{ in_array($item->status, ['approved','paid']) ? 'status-ok' : '' }}">{{ ucfirst($item->status) }}</span></td>
        <td><a class="button button-outline" href="{{ $url }}">{{ ($history || $monitor) ? 'Open record' : 'Open task' }}</a></td>
    </tr>
@empty
    <tr><td colspan="5" class="table-empty">{{ ($history || $monitor) ? 'No requests in this scope.' : 'No tasks awaiting your action.' }}</td></tr>
@endforelse
</tbody></table></div></section>
<div class="wf-pagination">{{ $items->links() }}</div>
@endif
@endsection
