@extends('layouts.app')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}?v=8">
<header class="page-header page-header-actions task-header">
    <h1>{{ $title }}</h1>
    <nav class="task-controls" aria-label="Task sections">
        <form method="GET" action="{{ route($taskRoute) }}" class="field" data-auto-submit>
            <label for="task-view" class="visually-hidden">Task view</label>
            <select id="task-view" name="tab">
                <option value="pending" @selected($tab==='pending')>Pending Task · {{ array_sum($counts) }}</option>
                <option value="attendance" @selected($tab==='attendance')>Attendance Request</option>
                @if(!$personal)
                    <option value="all" @selected($monitor)>All requests</option>
                    <option value="history" @selected($history)>History</option>
                @endif
            </select>
            <noscript><button class="button button-outline">View</button></noscript>
        </form>
        @if($tab !== 'attendance')
            <form method="GET" action="{{ route($taskRoute) }}" class="field" data-auto-submit>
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
    </nav>
</header>
@include('workflows.alerts')
@if($tab === 'attendance')
    @include('attendance.requests-content')
    <script defer src="{{ asset('assets/attendance-requests.js') }}?v=3"></script>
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
            @if($item->kind==='attendance' && $item->changes)<span class="row-secondary">Self-approved · Sole Team Lead</span>@endif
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
