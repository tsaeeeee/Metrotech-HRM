@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}?v=3">
<header class="page-header page-header-actions">
    <h1>{{ $title }}</h1>
    @if($type === 'team')
        <a href="{{ route('my.schedule') }}" class="button button-outline">My Schedule</a>
    @elseif(auth()->user()->hasRole(\App\Support\Roles::TEAM_LEAD))
        <a href="{{ route('team.schedule') }}" class="button button-outline">Team Schedule</a>
    @endif
</header>
@if(!$linked)
    <div class="message warning">Your login is not yet linked to an employee profile. Contact HR.</div>
@endif
<div class="roster-top">
    <nav class="week-switch" aria-label="Schedule week">
        <a class="button button-outline" href="{{ route($type === 'team' ? 'team.schedule' : 'my.schedule', ['week' => $weekStart->subWeek()->format('Y-m-d')]) }}">@include('partials.icon', ['name' => 'arrow-left']) Previous</a>
        <strong>{{ $weekStart->format('d M') }} – {{ $weekStart->addDays(6)->format('d M Y') }}</strong>
        <a class="button button-outline" href="{{ route($type === 'team' ? 'team.schedule' : 'my.schedule', ['week' => $weekStart->addWeek()->format('Y-m-d')]) }}">Next @include('partials.icon', ['name' => 'arrow-right'])</a>
    </nav>
</div>
<section class="panel">
    <div class="table-scroll" tabindex="0" role="region" aria-label="Scrollable table">
        <table class="module-table management-table roster-table">
            <thead><tr><th>Work Date</th>@if($type === 'team')<th>Employee</th>@endif<th>Team</th><th>Shift</th><th>Time</th><th>Worksite</th><th>Status</th></tr></thead>
            <tbody>
                @foreach($standby as $day)
                    <tr><td>{{ $day->work_date->format('D, d M Y') }}</td>
                        @if($type === 'team')<td>{{ $day->employee->full_name }}</td>@endif
                        <td>{{ $day->employee->currentMembership?->team?->name }}</td>
                        <td>ONCALL</td><td>—</td><td>—</td><td>Standby</td>
                    </tr>
                @endforeach
                @forelse($shifts->reject(fn ($s) => $s->status === 'cancelled' && $standby->contains(fn ($m) => $m->employee_id === $s->employee_id && $m->work_date->isSameDay($s->work_date))) as $shift)
                    <tr>
                        <td>{{ $shift->work_date->format('D, d M Y') }}</td>
                        @if($type === 'team')<td><strong>{{ $shift->employee?->full_name ?? '—' }}</strong></td>@endif
                        <td>{{ $shift->team?->name ?? '—' }}</td>
                        <td><strong>{{ $shift->shiftTemplate?->name ?? '—' }}</strong></td>
                        <td class="mono">{{ $shift->starts_at_utc->setTimezone($shift->timezone)->format('H:i') }} – {{ $shift->ends_at_utc->setTimezone($shift->timezone)->format('H:i') }}
                            @if($shift->ends_at_utc->setTimezone($shift->timezone)->toDateString() !== $shift->work_date->toDateString())<span class="row-secondary">(+1 day)</span>@endif
                        </td>
                        <td>{{ $shift->worksite?->name ?? 'Flexible location' }}</td>
                        <td><span class="status {{ $shift->status === 'scheduled' ? 'status-ok' : '' }}">{{ ucfirst($shift->status) }}</span></td>
                    </tr>
                @empty
                    @if($standby->isEmpty())<tr><td colspan="{{ $type === 'team' ? 7 : 6 }}" class="table-empty">No shifts scheduled for this week.</td></tr>@endif
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@if($leaves->isNotEmpty())
<section class="panel wf-schedule-leave"><div class="panel-heading"><h2>Approved leave</h2></div>
@foreach($leaves as $leave)<div class="wf-leave-row"><div>@if($type === 'team')<strong>{{ $leave->employee->full_name }} · </strong>@endif{{ \App\Models\LeaveRequest::TYPES[$leave->type] }}<span class="row-secondary">{{ $leave->date_from->format('d M') }} – {{ $leave->date_to->format('d M Y') }}</span></div><a href="{{ route('leave.show', $leave) }}">View leave</a></div>@endforeach
</section>
@endif
@endsection
