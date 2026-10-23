@extends('layouts.app')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}?v=3">
<header class="page-header"><h1>Timesheets</h1></header>
@include('workflows.alerts')
@if($queue->isNotEmpty())
<details class="panel wf-history" open>
    <summary>Needs attention · {{ $queue->count() }}{{ $queue->count() === 30 ? '+' : '' }}</summary>
    <div class="wf-queue">@foreach($queue as $item)
        <a href="{{ route('timesheets.show', [$item->employee_id, $item->team_id, 'week'=>$item->week_start->toDateString()]) }}">
            <strong>{{ $item->employee->full_name }}</strong><span>{{ $item->week_start->format('d M') }} · {{ ucfirst($item->status) }}</span>
        </a>
    @endforeach</div>
</details>
@endif
<div class="wf-toolbar">
    <nav class="week-switch" aria-label="Timesheet week">
        <a class="button button-outline" aria-label="Previous week" href="{{ route('timesheets.index', ['week'=>$week->subWeek()->toDateString()]) }}">@include('partials.icon', ['name'=>'arrow-left'])</a>
        <strong>{{ $week->format('d M') }} – {{ $week->addDays(6)->format('d M Y') }}</strong>
        <a class="button button-outline" aria-label="Next week" href="{{ route('timesheets.index', ['week'=>$week->addWeek()->toDateString()]) }}">@include('partials.icon', ['name'=>'arrow-right'])</a>
    </nav>
    <form method="GET" class="field" onchange="if(this.checkValidity()) this.requestSubmit()"><label for="week">Week of</label><input id="week" name="week" type="date" value="{{ $week->toDateString() }}" required><noscript><button class="button button-outline">View</button></noscript></form>
</div>
<section class="panel"><div class="table-scroll" tabindex="0" aria-label="Weekly timesheets">
<table class="module-table management-table"><thead><tr><th>Employee</th><th>Team</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($items as $item)
<tr><td><div class="wf-person"><strong>{{ $item['employee']->full_name }}</strong><span class="row-secondary">NIK {{ $item['employee']->employee_number }}</span></div></td><td>{{ $item['team']->name }}</td>
<td><span class="status {{ $item['sheet']?->status === 'approved' ? 'status-ok' : '' }}">{{ ucfirst($item['sheet']?->status ?? 'Unsubmitted') }}</span></td>
<td><a class="button button-outline" href="{{ route('timesheets.show', [$item['employee'], $item['team'], 'week'=>$week->toDateString()]) }}">Open week</a></td></tr>
@empty<tr><td colspan="4" class="table-empty">No employees or records in your scope.</td></tr>@endforelse
</tbody></table></div></section>
<div class="wf-pagination">{{ $items->links() }}</div>
@endsection
