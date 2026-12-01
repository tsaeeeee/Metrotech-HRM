@extends('layouts.app')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}">
<header class="page-header"><h1>Attendance requests</h1></header>
@include('workflows.alerts')
@if($people->isNotEmpty())
<details class="panel wf-history" @if($errors->any()) open @endif><summary>New attendance request</summary>
<form method="POST" action="{{ route('attendance.cases.store') }}" enctype="multipart/form-data" class="form-grid">@csrf
<label class="field">Employee<select name="employee_id" required>@foreach($people as $p)<option @selected(old('employee_id')==$p->id) value="{{ $p->id }}">{{ $p->full_name }} · {{ $p->employee_number }}</option>@endforeach</select></label>
<label class="field">Request type<select name="kind">@foreach(\App\Models\AttendanceCase::KINDS as $key=>$label)@continue(in_array($key,['schedule','leave_cancel']))<option value="{{ $key }}" @selected(old('kind')===$key)>{{ $label }}</option>@endforeach</select></label>
<label class="field">Roster date<input type="date" name="work_date" required value="{{ old('work_date',now('Asia/Jakarta')->toDateString()) }}"></label>
<label class="field field-full">Reason or supporting reference<textarea required name="reason" maxlength="2000">{{ old('reason') }}</textarea></label>
<label class="field">Supporting document (optional)<input type="file" name="document" accept="application/pdf,image/jpeg,image/png"><small>PDF, JPEG or PNG · up to 5 MB</small></label>
<details class="field-full"><summary>Missing checkout or emergency rest-day work</summary>
<label class="field">Actual checkout · worksite local time<input type="datetime-local" name="claimed_out" value="{{ old('claimed_out') }}"></label>
<label class="field">Unpaid break in minutes<input type="number" min="0" max="1440" name="unpaid_break_minutes" value="{{ old('unpaid_break_minutes') }}"></label>
<label><input type="checkbox" name="emergency" value="1" @checked(old('emergency'))> Emergency rest-day work · explain the emergency above</label></details>
<div><button class="button button-primary">Submit request</button></div></form></details>
@endif
@forelse($cases as $case)
<section class="panel wf-history"><h2>{{ \App\Models\AttendanceCase::KINDS[$case->kind] }} · {{ $case->work_date->format('d M Y') }}</h2>
<p>{{ $case->employee->full_name }} · {{ $case->team->name }} · {{ ucfirst($case->status) }}{{ $case->emergency ? ' · Emergency' : '' }}</p><p>{{ $case->reason }}</p>
@if($case->document_path && (auth()->user()->hasRole('hr_admin') || \App\Domain\Workflows\WorkflowAccess::own(auth()->user(),$case->employee_id) || \App\Domain\Workflows\WorkflowAccess::review(auth()->user(),$case->employee_id,$case->team_id) || \App\Domain\Workflows\WorkflowAccess::groupTeams(auth()->user())->whereKey($case->team_id)->exists()))
<a href="{{ route('attendance.cases.document',$case) }}">Download supporting document</a>@endif
@if($case->claimed_out)<p>Reported checkout: {{ $case->claimed_out->timezone('Asia/Jakarta')->format('d M H:i') }} WIB · {{ $case->unpaid_break_minutes }} unpaid break min</p>@endif
@if($case->decision_note)<p>{{ $case->decision_note }}</p>@endif
@php
$first=$case->status==='pending' && \App\Domain\Workflows\WorkflowAccess::review(auth()->user(),$case->employee_id,$case->team_id);
$final=$case->status==='reviewed' && \App\Domain\Workflows\WorkflowAccess::decide(auth()->user(),$case->employee_id,$case->team_id,$case->reviewed_by,$case->requested_by);
@endphp
@if($first || $final)
<form method="POST" action="{{ route('attendance.cases.decide',$case) }}">@csrf
<label class="field">Decision note<input name="note" maxlength="1000"></label>
<button class="button button-primary" name="action" value="{{ $first ? 'review' : 'approve' }}">{{ $first ? 'Review · send to Group Leader' : 'Approve' }}</button>
<button class="button button-outline" name="action" value="reject">Reject with reason</button></form>
@endif
@foreach($case->activities as $activity)<p>{{ $activity->started_at->timezone('Asia/Jakarta')->format('d M H:i') }} – {{ $activity->ended_at->timezone('Asia/Jakarta')->format('d M H:i') }} WIB · {{ $activity->minutes }} min · {{ $activity->description }} · {{ $activity->verified_by ? 'Verified' : 'Awaiting verification' }}</p>
@if(!$activity->verified_by && \App\Domain\Workflows\WorkflowAccess::review(auth()->user(),$case->employee_id,$case->team_id))
<form method="POST" action="{{ route('attendance.cases.verify',[$case,$activity]) }}">@csrf<button class="button button-outline">Verify interval</button></form>
@endif
@endforeach
@if(in_array($case->kind,['rest_work','oncall']) && $case->status==='approved' && \App\Domain\Workflows\WorkflowAccess::selfService(auth()->user(),$case->employee_id))
<form method="POST" class="form-grid" action="{{ route('attendance.cases.activity',$case) }}">@csrf
<label class="field">Actual start · WIB<input type="datetime-local" name="start" required></label>
<label class="field">Actual end · WIB<input type="datetime-local" name="end" required></label>
<label class="field field-full">Work performed<input name="description" required maxlength="1000"></label>
<div><button class="button button-outline">Record work</button></div></form>
@endif
</section>
@empty<p>No attendance requests in this view.</p>@endforelse
{{ $cases->links() }}
@endsection
