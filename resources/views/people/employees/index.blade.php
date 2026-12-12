@extends('layouts.app')

@section('content')
@php $canManage = auth()->user()->hasRole(\App\Support\Roles::HR_ADMIN); @endphp
<header class="page-header page-header-actions">
    <h1>Employees</h1>
    @if($canManage)
        <a class="button button-primary" href="{{ route('employees.create') }}">Add Employee</a>
    @endif
</header>

@if(session('success')) <div class="message success" role="status">{{ session('success') }}</div> @endif

<div class="panel records-panel">
    <form method="GET" action="{{ route('employees.index') }}" class="filter-bar employee-filters" role="search">
        <div class="field">
            <label for="q">Search Employee</label>
            <input id="q" name="q" type="search" maxlength="120" value="{{ $search }}" placeholder="Name, number, or email">
        </div>
        <div class="field">
            <label for="team">Team</label>
            <div class="select-wrap">
                <select id="team" name="team">
                    <option value="">All Teams</option>
                    @foreach($teams as $team)
                        <option value="{{ $team->id }}" @selected($teamFilter === $team->id)>{{ $team->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="employee-filter-actions">
        <button type="submit" class="button button-primary">Filter</button>
        <a href="{{ route('employees.index') }}" class="button button-outline">Reset</a>
        </div>
    </form>
    <div class="table-scroll" tabindex="0" role="region" aria-label="Scrollable table">
        <table class="module-table management-table">
            <thead><tr>
                <th>Employee ID</th><th>Employee</th><th>Division / Department</th><th>Position</th><th>Team</th><th>Status</th>
                @if($canManage)<th class="col-action">Action</th>@endif
            </tr></thead>
            <tbody>
            @forelse($employees as $employee)
                <tr>
                    <td class="mono">{{ $employee->employee_number }}</td>
                    <td>
                        <strong>{{ $employee->full_name }}</strong>
                        <div class="row-secondary">{{ $employee->work_email }}</div>
                    </td>
                    <td>{{ $employee->position?->division?->name ?? '—' }} → {{ $employee->position?->department?->name ?? '—' }}</td>
                    <td>{{ $employee->position?->name ?? '—' }}</td>
                    <td>
                        {{ $employee->currentMembership?->team?->name ?? 'Unassigned' }}
                        @if($employee->currentMembership?->team)
                            <div class="row-secondary">{{ $employee->currentMembership->team->policy_type === 'ms' ? 'MS' : 'Mobile' }}</div>
                        @endif
                    </td>
                    <td><span class="status {{ $employee->is_active ? 'status-ok' : '' }}">{{ $employee->is_active ? 'Active' : 'Inactive' }}</span></td>
                    @if($canManage)
                        <td class="col-action"><a class="row-icon" href="{{ route('employees.edit', $employee) }}" title="Edit">@include('partials.icon',['name'=>'edit'])<span class="visually-hidden">Edit</span></a></td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 7 : 6 }}" class="table-empty">No employees match the current filters.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($employees->hasPages())
<nav class="pagination" aria-label="Pages">
    <span>Page {{ $employees->currentPage() }} of {{ $employees->lastPage() }}</span>
    <div class="pagination-actions">
        @if($employees->previousPageUrl()) <a class="button button-outline" href="{{ $employees->previousPageUrl() }}">Previous</a> @endif
        @if($employees->nextPageUrl()) <a class="button button-outline" href="{{ $employees->nextPageUrl() }}">Next</a> @endif
    </div>
</nav>
@endif
@endsection
