@extends('layouts.app')

@section('content')
<header class="page-header page-header-actions">
    <h1>User Access</h1>
    <a class="button button-outline" href="{{ route('access.passwords') }}">Password Reset</a>
</header>
@if(session('success')) <div class="message success" role="status">{{ session('success') }}</div> @endif
<div class="panel">
    <div class="table-scroll" tabindex="0" role="region" aria-label="Scrollable table">
        <table class="module-table management-table">
            <thead><tr><th>Employee</th><th>Team</th><th>Account</th><th>Permission</th><th class="col-action">Action</th></tr></thead>
            <tbody>
                @forelse($employees as $employee)
                    <tr>
                        <td><strong>{{ $employee->full_name }}</strong><div class="row-secondary mono">{{ $employee->employee_number }}</div></td>
                        <td>{{ $employee->currentMembership?->team?->name ?? 'Unassigned' }}</td>
                        <td>
                            @if(!$employee->user)
                                <span class="status">Not provisioned</span>
                            @elseif($employee->user->is_active && $employee->is_active)
                                <span class="status status-ok">Active</span>
                            @else
                                <span class="status">Inactive / pending</span>
                            @endif
                        </td>
                        <td>{{ $employee->user ? \App\Support\Roles::label($employee->user->role) : '—' }}</td>
                        <td class="col-action"><a href="{{ route('access.edit', $employee) }}" class="text-link">Manage</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="table-empty">No employee profiles yet. Create them in Employees first.</td></tr>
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

