@extends('layouts.app')

@section('content')
@php $canManage = auth()->user()->hasRole(\App\Support\Roles::HR_ADMIN); @endphp
<header class="page-header page-header-actions">
    <h1>Schedule Details</h1>
    <div class="roster-header-actions">
        <a href="{{ route('roster-planner.index') }}" class="button button-outline">@include('partials.icon', ['name' => 'arrow-left']) Schedule</a>
        @if($canManage) <a href="{{ route('shift-assignments.create') }}" class="button button-primary">Assign Shift</a> @endif
    </div>
</header>
@if(session('success')) <div class="message success" role="status">{{ session('success') }}</div> @endif

<div class="roster-top">
    <nav class="week-switch" aria-label="Roster week">
        <a class="button button-outline" href="{{ route('shift-assignments.index', ['week' => $weekStart->subWeek()->format('Y-m-d'), 'team' => $teamFilter ?: null]) }}">@include('partials.icon', ['name' => 'arrow-left']) Previous</a>
        <strong>{{ $weekStart->format('d M') }} – {{ $weekEnd->format('d M Y') }}</strong>
        <a class="button button-outline" href="{{ route('shift-assignments.index', ['week' => $weekStart->addWeek()->format('Y-m-d'), 'team' => $teamFilter ?: null]) }}">Next @include('partials.icon', ['name' => 'arrow-right'])</a>
    </nav>
    <form class="roster-filters" method="GET" action="{{ route('shift-assignments.index') }}">
        <input type="hidden" name="week" value="{{ $weekStart->format('Y-m-d') }}">
        <label for="team" class="visually-hidden">Filter by team</label>
        <div class="select-wrap">
            <select id="team" name="team">
                <option value="">All Teams</option>
                @foreach($teams as $team)
                    <option value="{{ $team->id }}" @selected($team->id === $teamFilter)>{{ $team->name }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="button button-outline">Apply</button>
    </form>
</div>

<section class="panel">
    <div class="table-scroll" tabindex="0" role="region" aria-label="Scrollable table">
        <table class="module-table management-table roster-table">
            <thead><tr><th>Work Date</th><th>Employee</th><th>Team</th><th>Shift</th><th>Local Time</th><th>Worksite</th><th>Status</th>
                @if($canManage)<th class="col-action">Action</th>@endif
            </tr></thead>
            <tbody>
                @forelse($assignments as $assignment)
                    <tr>
                        <td>{{ $assignment->work_date->format('D, d M') }}</td>
                        <td><strong>{{ $assignment->employee?->full_name ?? '—' }}</strong>
                            <div class="row-secondary mono">{{ $assignment->employee?->employee_number }}</div>
                        </td>
                        <td>{{ $assignment->team?->name ?? '—' }}
                            <div class="row-secondary">{{ strtoupper($assignment->policy_type) }}</div>
                        </td>
                        <td>{{ $assignment->shiftTemplate?->name ?? '—' }}</td>
                        <td>
                            <span class="mono">{{ $assignment->starts_at_utc->setTimezone($assignment->timezone)->format('H:i') }}
                                – {{ $assignment->ends_at_utc->setTimezone($assignment->timezone)->format('H:i') }}</span>
                            @if($assignment->ends_at_utc->setTimezone($assignment->timezone)->format('Y-m-d') !== $assignment->work_date->format('Y-m-d'))
                                <span class="row-secondary">(+1 day)</span>
                            @endif
                            <div class="row-secondary">{{ str_replace('Asia/', '', $assignment->timezone) }}</div>
                        </td>
                        <td>{{ $assignment->worksite?->name ?? 'Flexible' }}</td>
                        <td><span class="status {{ $assignment->status === 'scheduled' ? 'status-ok' : '' }}">{{ ucfirst($assignment->status) }}</span></td>
                        @if($canManage)<td class="col-action"><a href="{{ route('shift-assignments.edit', $assignment) }}" class="row-icon" title="Edit">@include('partials.icon',['name'=>'edit'])<span class="visually-hidden">Edit</span></a></td>@endif
                    </tr>
                @empty
                    <tr><td class="table-empty" colspan="{{ $canManage ? 8 : 7 }}">No shifts scheduled for this week.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@if($assignments->hasPages())
<nav class="pagination" aria-label="Pages">
    <span>Page {{ $assignments->currentPage() }} of {{ $assignments->lastPage() }}</span>
    <div class="pagination-actions">
        @if($assignments->previousPageUrl()) <a class="button button-outline" href="{{ $assignments->previousPageUrl() }}">Previous</a> @endif
        @if($assignments->nextPageUrl()) <a class="button button-outline" href="{{ $assignments->nextPageUrl() }}">Next</a> @endif
    </div>
</nav>
@endif
@endsection
