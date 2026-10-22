@extends('layouts.app')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}?v=1">
<header class="page-header"><h1>Leave</h1></header>
@include('workflows.alerts')
@if($employees->isNotEmpty())
<details class="panel wf-card" @if($errors->any()) open @endif><summary>Request leave</summary>
<form method="POST" action="{{ route('leave.store') }}" class="wf-form">@csrf
<div class="form-grid">
<div class="field"><label for="leave-employee">Employee</label><select id="leave-employee" name="employee_id" required>@foreach($employees as $employee)<option value="{{ $employee->id }}" @selected((int) old('employee_id') === $employee->id)>{{ $employee->full_name }}</option>@endforeach</select></div>
<div class="field"><label for="leave-type">Type</label><select id="leave-type" name="type" required>@foreach(\App\Models\LeaveRequest::TYPES as $key=>$label)<option value="{{ $key }}" @selected(old('type') === $key)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label for="leave-from">From</label><input id="leave-from" type="date" name="date_from" value="{{ old('date_from') }}" required></div>
<div class="field"><label for="leave-to">Through</label><input id="leave-to" type="date" name="date_to" value="{{ old('date_to') }}" required></div>
<div class="field field-full"><label for="leave-reason">Reason</label><textarea id="leave-reason" name="reason" required minlength="3" maxlength="2000">{{ old('reason') }}</textarea></div>
</div><button class="button button-primary">Submit request</button>
</form></details>
@endif
<form method="GET" class="wf-filter field" onchange="this.requestSubmit()"><label for="leave-status">Status</label><select id="leave-status" name="status"><option value="">All requests</option>@foreach(['pending','reviewed','approved','rejected','cancelled'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>@endforeach</select><noscript><button class="button button-outline">View</button></noscript></form>
<section class="panel"><div class="table-scroll" tabindex="0" aria-label="Leave requests"><table class="module-table management-table"><thead><tr><th>Employee</th><th>Leave</th><th>Dates</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($leaves as $leave)<tr><td><strong>{{ $leave->employee->full_name }}</strong><span class="row-secondary">{{ $leave->team->name }}</span></td><td>{{ \App\Models\LeaveRequest::TYPES[$leave->type] }}</td><td>{{ $leave->date_from->format('d M Y') }} – {{ $leave->date_to->format('d M Y') }}</td><td><span class="status {{ $leave->status === 'approved' ? 'status-ok' : '' }}">{{ ucfirst($leave->status) }}</span></td><td><a class="button button-outline" href="{{ route('leave.show', $leave) }}">Open</a></td></tr>
@empty<tr><td colspan="5" class="table-empty">No leave requests.</td></tr>@endforelse
</tbody></table></div></section><div class="wf-pagination">{{ $leaves->links() }}</div>
@endsection
