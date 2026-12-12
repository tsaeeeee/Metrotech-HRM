@extends('layouts.app')

@section('content')
@php
    $plural = $kind . 's';
    $canManage = auth()->user()->hasRole(\App\Support\Roles::HR_ADMIN);
@endphp
<header class="page-header page-header-actions">
    <h1>{{ $title }}</h1>
    @if ($canManage)
        <a href="{{ route($plural . '.create') }}" class="button button-primary">Add {{ ucfirst($kind) }}</a>
    @endif
</header>

@if($errors->any())<div class="message error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@if (session('success'))
    <div class="message success" role="status">{{ session('success') }}</div>
@endif

<div class="panel">
    <div class="table-scroll" tabindex="0" role="region" aria-label="Scrollable table">
        <table class="module-table management-table">
            <thead><tr>
                @if ($kind === 'department')
                    <th>Code</th><th>Department</th><th>Division</th>
                @elseif ($kind === 'position')
                    <th>Position</th><th>Division</th><th>Departments</th>
                @elseif ($kind === 'division')
                    <th>Division</th><th>Department</th>
                @else
                    <th>Code</th><th>Worksite</th><th>GPS Coordinates</th><th>Radius</th>
                @endif
                <th>Status</th>
                @if ($canManage)<th class="col-action">Action</th>@endif
            </tr></thead>
            <tbody>
                @forelse ($records as $record)
                    <tr>
                        @if ($kind === 'department')
                            <td class="mono">{{ $record->code }}</td>
                            <td>{{ $record->name }}</td><td>{{ $record->division?->name ?? '—' }}</td>
                        @elseif ($kind === 'position')
                            <td>{{ $record->name }}</td>
                            <td>{{ $record->division?->name ?? '—' }}</td>
                            <td>{{ $record->department?->name ?? '—' }}</td>
                        @elseif ($kind === 'division')
                            <td>{{ $record->name }}</td><td>{{ $record->departments_count }}</td>
                        @else
                            <td class="mono">{{ $record->code }}</td>
                            <td>
                                <strong>{{ $record->name }}</strong>
                                @if ($record->address)<div class="row-secondary">{{ $record->address }}</div>@endif
                            </td>
                            <td class="mono">{{ $record->latitude }}, {{ $record->longitude }}</td>
                            <td>{{ config('company_policy.enabled') ? min(30,$record->geofence_radius_m) : $record->geofence_radius_m }} m</td>
                        @endif
                        <td><span class="status {{ $record->is_active ? 'status-ok' : '' }}">{{ $record->is_active ? 'Active' : 'Inactive' }}</span></td>
                        @if ($canManage)
                            <td class="col-action"><div class="row-actions"><a href="{{ route($plural . '.edit', $record) }}" class="row-icon" title="Edit">@include('partials.icon',['name'=>'edit'])<span class="visually-hidden">Edit</span></a>
                            @if(in_array($kind,['department','division','position'],true))
                            <form method="POST" action="{{ route($plural.'.destroy',$record) }}" data-confirm="Delete {{ $kind }} {{ $record->name }}? This is allowed only when it is unused.">@csrf @method('DELETE')<button class="row-icon button-danger" type="submit" title="Delete">@include('partials.icon',['name'=>'trash'])<span class="visually-hidden">Delete</span></button></form>
                            @endif</div></td>
                        @endif
                    </tr>
                @empty
                    <tr><td class="table-empty" colspan="{{ $kind === 'worksite' ? ($canManage ? 6 : 5) : ($canManage ? (in_array($kind,['position','department']) ? 5 : 4) : (in_array($kind,['position','department']) ? 4 : 3)) }}">No {{ strtolower($title) }} added yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if ($records->hasPages())
    <nav class="pagination" aria-label="Pages">
        <span>Page {{ $records->currentPage() }} of {{ $records->lastPage() }}</span>
        <div class="pagination-actions">
            @if ($records->previousPageUrl())
                <a class="button button-outline" href="{{ $records->previousPageUrl() }}">Previous</a>
            @endif
            @if ($records->nextPageUrl())
                <a class="button button-outline" href="{{ $records->nextPageUrl() }}">Next</a>
            @endif
        </div>
    </nav>
@endif
@endsection
