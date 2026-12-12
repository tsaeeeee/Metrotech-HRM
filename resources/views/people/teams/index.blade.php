@extends('layouts.app')

@section('content')
@php $canManage = auth()->user()->hasRole(\App\Support\Roles::HR_ADMIN); @endphp
<header class="page-header page-header-actions">
    <h1>Teams</h1>
    @if($canManage)
        <a class="button button-primary" href="{{ route('teams.create') }}">Add Team</a>
    @endif
</header>

@if(session('success')) <div class="message success" role="status">{{ session('success') }}</div> @endif

<div class="panel">
    <div class="table-scroll" tabindex="0" role="region" aria-label="Scrollable table">
        <table class="module-table management-table">
            <thead><tr>
                <th>Code</th><th>Team</th><th>Attendance Policy</th><th>Assigned</th><th>Status</th>
                @if($canManage)<th class="col-action">Action</th>@endif
            </tr></thead>
            <tbody>
            @forelse($teams as $team)
                <tr>
                    <td class="mono">{{ $team->code }}</td>
                    <td><strong>{{ $team->name }}</strong></td>
                    <td>{{ $team->policyLabel() }}</td>
                    <td>{{ $team->active_memberships_count }}</td>
                    <td><span class="status {{ $team->is_active ? 'status-ok' : '' }}">{{ $team->is_active ? 'Active' : 'Inactive' }}</span></td>
                    @if($canManage)
                        <td class="col-action"><a class="row-icon" href="{{ route('teams.edit', $team) }}" title="Edit">@include('partials.icon',['name'=>'edit'])<span class="visually-hidden">Edit</span></a></td>
                    @endif
                </tr>
            @empty
                <tr><td class="table-empty" colspan="{{ $canManage ? 6 : 5 }}">No teams added yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@if($teams->hasPages())
<nav class="pagination" aria-label="Pages">
    <span>Page {{ $teams->currentPage() }} of {{ $teams->lastPage() }}</span>
    <div class="pagination-actions">
        @if($teams->previousPageUrl()) <a class="button button-outline" href="{{ $teams->previousPageUrl() }}">Previous</a> @endif
        @if($teams->nextPageUrl()) <a class="button button-outline" href="{{ $teams->nextPageUrl() }}">Next</a> @endif
    </div>
</nav>
@endif
@endsection
