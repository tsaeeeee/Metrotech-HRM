@extends('layouts.app')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}?v=4">
<header class="page-header page-header-actions"><h1>Leave</h1><div class="wf-actions">
<button type="button" class="button button-outline" data-wf-open="leave-policy">Leave policy</button>
@if($employees->isNotEmpty())<button type="button" class="button button-primary" data-wf-open="leave-request">Request leave</button>@endif
</div></header>
@include('workflows.alerts')
@if($employees->isEmpty() && !auth()->user()->hasRole('executive'))<div class="message" role="status">No eligible employee is available. HR must activate the employee profile and assign an active team before a leave request can be created.</div>@endif
<section class="panel wf-balance-panel">
<div class="wf-balance-heading"><h2>{{ $balanceType === 'annual' ? 'Annual leave balance' : 'Leave balance' }}</h2>
<form method="GET" class="wf-balance-filters">
<input type="hidden" name="status" value="{{ request('status') }}">
<div class="field wf-type-filter"><label for="balance-type" class="visually-hidden">Type of leave</label><select id="balance-type" name="balance_type" data-auto-submit>@foreach(\App\Models\LeaveRequest::TYPES as $key=>$label)<option value="{{ $key }}" @selected($balanceType === $key)>{{ $label }}</option>@endforeach</select></div>
@if($balanceType === 'annual')
<div class="field wf-date-filter"><label for="balance-date">As of</label><input id="balance-date" type="date" name="balance_date" value="{{ $balanceDate }}" required data-auto-submit></div>
@else
<input type="hidden" name="balance_date" value="{{ $balanceDate }}">
@endif
<noscript><button class="button button-outline">View</button></noscript>
</form></div>
@if($balanceType === 'annual')
<div class="table-scroll" tabindex="0" aria-label="Annual leave balances"><table class="module-table management-table wf-balances"><thead><tr><th>Employee</th><th>Period</th><th>Allowance</th><th>Used</th><th>Pending</th><th>Available</th>@if(auth()->user()->hasRole('hr_admin'))<th></th>@endif</tr></thead><tbody>
@forelse($balances as $balance)
@php
    $person = $balance['employee']; $allowance = $balance['allowance']; $usage = $balance['usage'];
    $eligibleOn = $person->employment_started_on?->addYearNoOverflow();
    $advanced = config('company_policy.enabled') && $allowance?->advance_ref && $person->employment_started_on?->toDateString() <= $balanceDate;
    $ready = $eligibleOn && ($eligibleOn->toDateString() <= $balanceDate || $advanced) && $allowance && (!$usage['unknown'] || $allowance->legacy_reviewed);
    $edit = ['type'=>'annual','event_date'=>'','employee_id'=>$person->id,'version'=>$allowance?->version ?? 0,'period_from'=>$allowance?->period_from->toDateString() ?? '',
        'period_to'=>$allowance?->period_to->toDateString() ?? '', 'entitlement'=>$allowance?->entitlement ?? 12,'carryover'=>$allowance?->carryover ?? 0,
        'opening_used'=>$allowance?->opening_used ?? 0,'legacy_reviewed'=>$allowance?->legacy_reviewed ?? false,'advance_ref'=>$allowance?->advance_ref, 'evaluation_ref'=>$allowance?->evaluation_ref, 'carryover_ref'=>$allowance?->carryover_ref, 'reconcile_required'=>($usage['unknown'] ?? 0) > 0];
@endphp
<tr><td><div class="wf-person"><strong>{{ $person->full_name }}</strong><span class="row-secondary">NIK {{ $person->employee_number }}</span></div></td>
<td><div class="wf-person">@if($allowance)<span>{{ $allowance->period_from->format('d M Y') }} – {{ $allowance->period_to->format('d M Y') }}</span>@else<span class="row-secondary">Not configured</span>@endif
@if(!$eligibleOn)<span class="wf-warning">Employment date needed</span>@elseif($advanced)<span class="row-secondary">Advance authorized</span>@elseif($eligibleOn->toDateString() > $balanceDate)<span class="row-secondary">Eligible {{ $eligibleOn->format('d M Y') }}</span>@elseif($usage && $usage['unknown'] && !$allowance->legacy_reviewed)<span class="wf-warning">Reconcile earlier leave</span>@endif</div></td>
<td>{{ $usage ? $usage['total'] : '—' }}@if($allowance?->carryover)<span class="row-secondary">incl. {{ $allowance->carryover }} carried</span>@endif</td>
<td>{{ $usage ? $usage['used'] : '—' }}</td><td>{{ $usage ? $usage['pending'] : '—' }}</td><td><strong>{{ $ready ? $usage['available'] : '—' }}</strong></td>
@if(auth()->user()->hasRole('hr_admin'))<td><button type="button" class="button button-outline" data-allowance="{{ json_encode($edit) }}">{{ $allowance ? 'Edit balance' : 'Set allowance' }}</button></td>@endif</tr>
@empty<tr><td colspan="7" class="table-empty">No employees in your scope.</td></tr>@endforelse
</tbody></table></div><div class="wf-balance-foot">Days · Pending requests reserve annual leave. Sick and special leave use separate entitlements.</div>
@else
@include('workflows.leave.case-balances')
@endif
</section><div class="wf-pagination">{{ $balanceType === 'annual' ? $balances->links() : $cases->links() }}</div>
<div class="wf-toolbar wf-request-heading"><h2>Requests</h2><form method="GET" class="field" data-auto-submit><input type="hidden" name="balance_date" value="{{ $balanceDate }}"><input type="hidden" name="balance_type" value="{{ $balanceType }}"><label for="leave-status" class="visually-hidden">Request status</label><select id="leave-status" name="status"><option value="">All requests</option>@foreach(['pending','reviewed','approved','rejected','cancelled'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>@endforeach</select><noscript><button class="button button-outline">View</button></noscript></form></div>
<section class="panel"><div class="table-scroll" tabindex="0" aria-label="Leave requests"><table class="module-table management-table"><thead><tr><th>Employee</th><th>Leave</th><th>Dates</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($leaves as $leave)<tr><td><div class="wf-person"><strong>{{ $leave->employee->full_name }}</strong><span class="row-secondary">NIK {{ $leave->employee->employee_number }} · {{ $leave->team->name }}</span></div></td><td>{{ \App\Models\LeaveRequest::TYPES[$leave->type] }}</td><td>{{ $leave->date_from->format('d M Y') }} – {{ $leave->date_to->format('d M Y') }}</td><td><span class="status {{ $leave->status === 'approved' ? 'status-ok' : '' }}">{{ ucfirst($leave->status) }}</span></td><td><a class="button button-outline" href="{{ route('leave.show', $leave) }}">Open</a></td></tr>
@empty<tr><td colspan="5" class="table-empty">No leave requests.</td></tr>@endforelse
</tbody></table></div></section><div class="wf-pagination">{{ $leaves->links() }}</div>
@if($employees->isNotEmpty())
<dialog id="leave-request" class="wf-dialog" aria-labelledby="leave-request-title" data-reopen="{{ (old('_form') === 'request' || request('request') === '1') ? 'true' : 'false' }}">
<div class="wf-dialog-head"><h2 id="leave-request-title">Request leave</h2><button type="button" class="button button-ghost" data-wf-close aria-label="Close request form">@include('partials.icon',['name'=>'close'])</button></div>
<form method="POST" action="{{ route('leave.store') }}" class="wf-form" id="leave-request-form" enctype="multipart/form-data" data-preview="{{ route('leave.preview') }}">@csrf<input type="hidden" name="_form" value="request">
@if(old('_form') === 'request')@include('workflows.alerts')@endif
<div class="form-grid">
<div class="field field-full"><label for="leave-employee">Employee</label><select id="leave-employee" name="employee_id" required>@foreach($employees as $employee)<option value="{{ $employee->id }}" @selected((int) old('employee_id') === $employee->id)>{{ $employee->full_name }} · {{ $employee->employee_number }}</option>@endforeach</select></div>
<div class="field field-full"><label for="leave-type">Type of leave</label><select id="leave-type" name="type" required>@foreach(\App\Models\LeaveRequest::TYPES as $key=>$label)<option value="{{ $key }}" data-rule="{{ json_encode(\App\Domain\Workflows\LeavePolicy::rule($key)) }}" @selected(old('type','annual') === $key)>{{ $label }}</option>@endforeach</select></div>
<details class="wf-inline-help field-full"><summary>View policy</summary><p class="wf-rule" id="leave-rule"></p></details>
<div class="field field-full" data-event-field><label for="leave-event">Event / case date</label><input id="leave-event" type="date" name="event_date" value="{{ old('event_date') }}"><span class="wf-rule">Use the same event date for split requests.</span></div>
<div class="field"><label for="leave-from">From</label><input id="leave-from" type="date" name="date_from" value="{{ old('date_from') }}" required></div>
<div class="field"><label for="leave-to">Through</label><input id="leave-to" type="date" name="date_to" value="{{ old('date_to') }}" required></div>
<p class="wf-balance-preview field-full" id="leave-preview" role="status" hidden></p>
<div class="field field-full"><label for="leave-reason">Reason</label><textarea id="leave-reason" name="reason" rows="3" required minlength="3" maxlength="2000">{{ old('reason') }}</textarea></div>
<label class="field field-full" for="leave-document"><span id="leave-document-label">Supporting document (optional)</span><input id="leave-document" type="file" name="document" accept="application/pdf,image/jpeg,image/png"><small>Choose a PDF, JPEG or PNG · up to 5 MB. Visible only to you and authorized reviewers.</small></label>
<details class="wf-form-extra field-full" data-reference-field><summary>Supporting reference <span data-reference-optional>(optional)</span></summary><div class="field"><label for="leave-reference">Document reference</label><input id="leave-reference" name="supporting_reference" value="{{ old('supporting_reference') }}" maxlength="255" placeholder="Reference shared with HR"><span class="wf-rule">Avoid including medical details.</span></div></details>
</div><div class="wf-dialog-actions"><button type="button" class="button button-outline" data-wf-close>Cancel</button><button id="leave-submit" class="button button-primary">Submit request</button></div>
</form></dialog>
@endif
@if(auth()->user()->hasRole('hr_admin'))
<dialog id="leave-allowance" class="wf-dialog" aria-labelledby="leave-allowance-title" data-reopen="{{ old('_form') === 'allowance' ? 'true' : 'false' }}">
<div class="wf-dialog-head"><h2 id="leave-allowance-title">Leave allowance</h2><button type="button" class="button button-ghost" data-wf-close aria-label="Close allowance form">@include('partials.icon',['name'=>'close'])</button></div>
<form method="POST" action="{{ route('leave.allowance') }}" class="wf-form" id="leave-allowance-form" data-lookup="{{ route('leave.allowance.lookup') }}">@csrf<input type="hidden" name="_form" value="allowance"><input type="hidden" name="version" value="{{ old('version',0) }}">
@if(old('_form') === 'allowance')@include('workflows.alerts')@endif
<div class="form-grid">
<div class="field field-full"><label for="allowance-employee">Employee</label><select id="allowance-employee" name="employee_id" required>@foreach($employees as $employee)<option value="{{ $employee->id }}" @selected((int) old('employee_id') === $employee->id)>{{ $employee->full_name }} · {{ $employee->employee_number }}</option>@endforeach</select></div>
<div class="field field-full"><label for="allowance-type">Type of leave</label><select id="allowance-type" name="type" required>@foreach(\App\Models\LeaveRequest::TYPES as $key=>$label)<option value="{{ $key }}" data-fixed="{{ \App\Domain\Workflows\CaseLeave::FIXED[$key] ?? '' }}" data-unit="{{ \App\Domain\Workflows\CaseLeave::unit($key) }}" data-rule="{{ \App\Domain\Workflows\LeavePolicy::rule($key)['rule'] }}" @selected(old('type','annual') === $key)>{{ $label }}</option>@endforeach</select></div>
<details class="wf-inline-help field-full"><summary>View policy</summary><p class="wf-rule" id="allowance-rule"></p></details>
<p id="allowance-feedback" class="wf-rule wf-warning field-full" role="alert" hidden></p>
<div class="field field-full" data-case-field hidden><label for="allowance-event">Event / case date</label><input id="allowance-event" type="date" name="event_date" value="{{ old('event_date') }}"><span class="wf-rule">Use the same date for every request in this event.</span></div>
<div class="field"><label for="allowance-from">Period starts</label><input id="allowance-from" type="date" name="period_from" value="{{ old('period_from') }}" required></div>
<div class="field"><label for="allowance-to">Period ends</label><input id="allowance-to" type="date" name="period_to" value="{{ old('period_to') }}" required></div>
<div class="field field-full"><label for="allowance-days" id="allowance-days-label">Allowance · working days</label><input id="allowance-days" type="number" name="entitlement" min="12" max="366" value="{{ old('entitlement',12) }}" required></div>
@if(config('company_policy.enabled'))
<div class="field field-full" data-annual-only><label for="evaluation_ref">Evaluation reference · required for 15 days</label><input id="evaluation_ref" name="evaluation_ref" maxlength="255" value="{{ old('evaluation_ref') }}"></div>
<div class="field field-full" data-annual-only><label for="carryover_ref">Written supervisor approval · required for carryover</label><input id="carryover_ref" name="carryover_ref" maxlength="255" value="{{ old('carryover_ref') }}"></div>
<div class="field field-full" data-annual-only><label for="advance_ref">Written advance authorization · only for early eligibility</label><input id="advance_ref" name="advance_ref" maxlength="255" value="{{ old('advance_ref') }}"></div>
@endif
<details id="allowance-opening" class="wf-form-extra field-full" @if(old('_form') === 'allowance' && (old('carryover') || old('opening_used') || old('legacy_reviewed') || $errors->any())) open @endif>
<summary>Opening balance adjustments</summary>
<div class="form-grid">
<div class="field" data-annual-only><label for="allowance-carried">Carried over (days)</label><input id="allowance-carried" type="number" name="carryover" min="0" max="366" value="{{ old('carryover',0) }}" required></div>
<div class="field"><label for="allowance-used">Previously used (days)</label><input id="allowance-used" type="number" name="opening_used" min="0" max="732" value="{{ old('opening_used',0) }}" required></div>
<p class="wf-rule field-full">Only enter usage outside this system. Recorded requests are counted automatically.</p>
<label class="wf-check field-full" data-annual-only><input type="checkbox" name="legacy_reviewed" value="1" @checked(old('legacy_reviewed'))><span>Earlier leave without roster records is included in previously used days.</span></label>
</div></details>
<div class="field field-full"><label for="allowance-reason">Reason for setting this balance</label><textarea id="allowance-reason" name="reason" rows="3" required minlength="3" maxlength="2000">{{ old('reason') }}</textarea></div>
<details id="allowance-support" class="wf-form-extra field-full" data-case-field hidden><summary>Supporting reference <span id="allowance-reference-optional">(optional)</span></summary><div class="field"><label for="allowance-reference">Medical / agreement reference</label><input id="allowance-reference" name="supporting_reference" maxlength="255" value="{{ old('supporting_reference') }}"></div></details>
</div><div class="wf-dialog-actions"><button type="button" class="button button-outline" data-wf-close>Cancel</button><button type="submit" class="button button-primary">Save allowance</button></div></form>
</dialog>
@endif
<dialog id="leave-policy" class="wf-dialog wf-policy-dialog" aria-labelledby="leave-policy-title"><div class="wf-dialog-head"><h2 id="leave-policy-title">Leave entitlements · Indonesia</h2><button type="button" class="button button-ghost" data-wf-close aria-label="Close leave policy">@include('partials.icon',['name'=>'close'])</button></div>
<div class="wf-policy-body" tabindex="0" aria-label="Leave policy list"><table class="wf-policy-table"><thead><tr><th>Leave</th><th>Entitlement / basis</th></tr></thead><tbody>@foreach(\App\Domain\Workflows\LeavePolicy::RULES as $key=>$rule)<tr><td>{{ \App\Models\LeaveRequest::TYPES[$key] }}</td><td>{{ \App\Domain\Workflows\LeavePolicy::rule($key)['rule'] }}<span class="row-secondary">{{ $rule['basis'] }}</span></td></tr>@endforeach</tbody></table>
<p class="wf-rule">Statutory references are minimum rights, not caps on better company benefits. HR verifies event dates, supporting documents and company terms. Annual periods and carryover follow company policy.</p>
<p class="wf-policy-sources"><a href="https://jdih.kemnaker.go.id/asset/data_puu/2023UU06_Naker.pdf" target="_blank" rel="noopener">UU 6/2023</a> · <a href="https://jdih.kemnaker.go.id/asset/data_puu/peraturan_file_13.pdf" target="_blank" rel="noopener">UU 13/2003</a> · <a href="https://peraturan.bpk.go.id/Download/349268/UU%20Nomor%204%20Tahun%202024.pdf" target="_blank" rel="noopener">UU 4/2024</a></p></div></dialog>
<script defer src="{{ asset('assets/leave.js') }}?v=5"></script>
@endsection
