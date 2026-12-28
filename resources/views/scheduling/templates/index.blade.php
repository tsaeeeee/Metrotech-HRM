@extends('layouts.app')

@section('content')
@php $canManage = auth()->user()->hasRole(\App\Support\Roles::HR_ADMIN); @endphp
<header class="page-header page-header-actions">
    <h1>Shift Roster</h1>
    @if($canManage) <a href="{{ route('shift-templates.create') }}" class="button button-primary">Add Shift Roster</a> @endif
</header>
@if(session('success')) <div class="message success" role="status">{{ session('success') }}</div> @endif
@if($errors->any())<div class="message error" role="alert">{{ $errors->first() }}</div>@endif
<section class="panel">
    <div class="table-scroll" tabindex="0" role="region" aria-label="Scrollable table">
        <table class="module-table management-table">
            <thead><tr>
                <th>Code</th><th>Shift</th><th>Start</th><th>End</th><th>Duration</th><th>Assignments</th><th>Status</th>
                @if($canManage)<th class="col-action">Action</th>@endif
            </tr></thead>
            <tbody>
                @forelse($templates as $template)
                    <tr>
                        <td class="mono">{{ $template->code }}</td>
                        <td><strong>{{ $template->name }}</strong></td>
                        <td class="mono">{{ $template->start_time }}</td>
                        <td class="mono">{{ $template->end_time }}</td>
                        <td>{{ floor($template->duration_minutes/60) }}h {{ $template->duration_minutes % 60 }}m @if($template->end_time <= $template->start_time) <span class="row-secondary">(+1 day)</span> @endif</td>
                        <td>{{ $template->assignments_count }}</td>
                        <td><span class="status {{ $template->is_active ? 'status-ok' : '' }}">{{ $template->is_active ? 'Active' : 'Inactive' }}</span></td>
                        @if($canManage)<td class="col-action"><a href="{{ route('shift-templates.edit', $template) }}" class="row-icon" title="Edit">@include('partials.icon',['name'=>'edit'])<span class="visually-hidden">Edit</span></a>
                        <form style="display:inline" method="post" action="{{ route('shift-templates.destroy', $template) }}"
                              onsubmit="return confirm('Delete {{ $template->code }}? Future shifts without attendance will change to ONCALL{{ config('company_policy.enabled') ? ' after approval' : '' }}. Started shifts and history will stay unchanged.')">
                            @csrf @method('DELETE')
                            <button class="row-icon" aria-label="Delete {{ $template->code }}" title="Delete shift roster" type="submit">@include('partials.icon',['name'=>'trash'])</button>
                        </form></td>@endif
                    </tr>
                @empty
                    <tr><td class="table-empty" colspan="{{ $canManage ? 8 : 7 }}">No shift roster entries added yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@if($templates->hasPages())
<nav class="pagination" aria-label="Pages">
    <span>Page {{ $templates->currentPage() }} of {{ $templates->lastPage() }}</span>
    <div class="pagination-actions">
        @if($templates->previousPageUrl()) <a class="button button-outline" href="{{ $templates->previousPageUrl() }}">Previous</a> @endif
        @if($templates->nextPageUrl()) <a class="button button-outline" href="{{ $templates->nextPageUrl() }}">Next</a> @endif
    </div>
</nav>
@endif
@endsection
