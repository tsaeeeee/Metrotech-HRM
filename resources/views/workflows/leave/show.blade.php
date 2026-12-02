@extends('layouts.app')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}?v=3">
<header class="page-header page-header-actions"><h1>{{ $leave->employee->full_name }}</h1><a class="button button-outline" href="{{ auth()->user()->hasRole('executive') ? route('approvals.index') : route('leave.index') }}">{{ auth()->user()->hasRole('executive') ? 'Task Review' : 'Leave' }}</a></header>
@include('workflows.alerts')
<p class="wf-flow">Employee <span aria-hidden="true">→</span> {{ config('company_policy.enabled') ? 'Team Leader' : 'Team Lead / HR' }} <span aria-hidden="true">→</span> {{ config('company_policy.enabled') ? 'Group Leader' : 'Executive' }}</p>
<section class="panel wf-card">
<div class="wf-toolbar"><strong>{{ \App\Models\LeaveRequest::TYPES[$leave->type] }}</strong><span class="status {{ $leave->status === 'approved' ? 'status-ok' : '' }}">{{ ucfirst($leave->status) }}</span></div>
<p>{{ $leave->date_from->format('d M Y') }} – {{ $leave->date_to->format('d M Y') }} · {{ (int) $leave->date_from->diffInDays($leave->date_to) + 1 }} calendar days</p>
@if($leave->annual_work_dates !== null)<p>{{ count($leave->annual_work_dates) }} working days · Annual allowance</p>@endif
@if($caseBalance)<p>{{ count($leave->entitlement_dates ?? []) }} {{ \App\Domain\Workflows\CaseLeave::unit($leave->type) }} days requested · {{ $caseBalance['available'] === null ? 'Duration awaiting review confirmation' : $caseBalance['available'].' days available for this event' }}</p>@endif
@if($leave->event_date)<p>Event date: {{ $leave->event_date->format('d M Y') }}</p>@endif
@if($leave->document_path && ($own || auth()->user()->hasRole('hr_admin') || $reviewer || \App\Domain\Workflows\WorkflowAccess::groupTeams(auth()->user())->whereKey($leave->team_id)->exists()))
<a href="{{ route('leave.document',$leave) }}">Download supporting document</a>
@endif
@if($leave->supporting_reference)<p class="wf-reason">Supporting reference: {{ $leave->supporting_reference }}</p>@endif
<p class="wf-rule">{{ \App\Domain\Workflows\LeavePolicy::rule($leave->type)['rule'] }}</p>
<span class="row-secondary">{{ $leave->team->name }}</span><p class="wf-reason">{{ $leave->reason }}</p>
@if($leave->status === 'approved')<span class="row-secondary">{{ count($leave->schedule_backup ?? []) }} shifts covered · Schedule updated</span>@endif
</section>
@php
    $open = in_array($leave->status, ['pending','reviewed']);
    $canCancel = ($open && ($own || auth()->user()->hasRole('hr_admin'))) || ($leave->status === 'approved' && !config('company_policy.enabled') && ($owner || (auth()->user()->hasRole('hr_admin') && !$own)));
@endphp
@if(($open && ($reviewer || $owner)) || $canCancel)
<form method="POST" action="{{ route('leave.transition', $leave) }}" class="panel wf-card wf-form">@csrf
<input type="hidden" name="version" value="{{ $leave->version }}">
<div class="field"><label for="leave-note">Note</label><textarea id="leave-note" name="note" maxlength="2000" placeholder="Required for rejection or cancellation">{{ old('note') }}</textarea></div>
@if($reviewer && $leave->status === 'pending' && \App\Domain\Workflows\LeavePolicy::needsVerification($leave->type))
<label class="wf-check"><input type="checkbox" name="basis_verified" value="1" @checked(old('basis_verified'))><span>I have verified the event, leave duration and supporting documents / company terms.</span></label>
@endif
@if($caseBalance && $caseBalance['total'] === null && $reviewer && $leave->status === 'pending')<p class="wf-rule">Review confirms the requested duration for this case. Check the supporting basis before sending it for final approval.</p>@endif
<div class="wf-actions">
@if($reviewer && $leave->status === 'pending')<button class="button button-primary" name="action" value="review">Reviewed · Send to {{ config('company_policy.enabled') ? 'Group Leader' : 'Executive' }}</button>@endif
@if($owner && $leave->status === 'reviewed')<button class="button button-primary" name="action" value="approve">Approve leave</button>@endif
@if($open && (config('company_policy.enabled') ? (($reviewer && $leave->status === 'pending') || ($owner && $leave->status === 'reviewed')) : ($reviewer || $owner)))<button class="button button-outline" name="action" value="reject">Reject</button>@endif
@if($canCancel)<button class="button button-outline" name="action" value="cancel">{{ $leave->status === 'approved' ? 'Cancel leave & restore shifts' : 'Withdraw request' }}</button>@endif
</div></form>
@endif
@if(config('company_policy.enabled') && $own && $leave->status==='approved' && $leave->date_from->toDateString()>now('Asia/Jakarta')->toDateString())
<form method="POST" action="{{ route('leave.cancellation',$leave) }}" class="panel wf-form">@csrf
<label class="field">Cancellation reason<textarea name="reason" required minlength="3" maxlength="2000"></textarea></label>
<button class="button button-outline">Request cancellation</button></form>
@endif
@include('workflows.history', ['events'=>$leave->events])
@endsection
