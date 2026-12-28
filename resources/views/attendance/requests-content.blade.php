<div class="wf-attendance-top"><p class="wf-flow">{{ ($checkin ?? null) || ($checkout ?? null) ? 'Missing punches require approval from the original shift’s Team Leader.' : 'Missing Clock In and Missing Clock Out go to the original shift’s Team Leader. Other requests go to a Team Leader or Group Leader.' }}</p>@if($people->isNotEmpty())<button class="button button-primary" type="button" data-open-dialog="attendance-request">New request</button>@endif</div>
@if($people->isEmpty() && !auth()->user()->hasRole('executive'))<div class="message" role="status">An active employee profile and active team assignment are required. Contact HR to complete your setup.</div>@endif
@if($people->isNotEmpty())
<dialog class="wf-dialog" id="attendance-request" aria-labelledby="attendance-request-title" data-reopen="{{ old('_form')==='attendance-request' || ($checkout ?? null) || ($checkin ?? null) ? 'true' : 'false' }}">
<div class="wf-dialog-head"><h2 id="attendance-request-title">Attendance request</h2><button class="button button-ghost" type="button" data-close-dialog aria-label="Close request">@include('partials.icon',['name'=>'close'])</button></div>
<form method="POST" id="attendance-request-form" action="{{ route('attendance.cases.store') }}" enctype="multipart/form-data" class="wf-form">@csrf<input type="hidden" name="_form" value="attendance-request">
@if(old('_form')==='attendance-request')@include('workflows.alerts')@endif
@if($checkin ?? null)
<input type="hidden" name="checkin_shift_id" value="{{ $checkin->id }}">
<p class="wf-rule">{{ $checkin->team?->name }} · {{ $checkin->starts_at_utc->timezone($checkin->timezone)->format('d M Y H:i') }} – {{ $checkin->ends_at_utc->timezone($checkin->timezone)->format('d M Y H:i T') }}</p>
@endif
@if($checkout ?? null)
<input type="hidden" name="checkout_session_id" value="{{ $checkout->id }}">
<p class="wf-rule">Clock In · {{ $checkout->clock_in_at_utc->timezone($checkout->timezone)->format('d M Y H:i T') }} · {{ $checkout->assignment?->team?->name }}</p>
@endif
<div class="form-grid">
<label class="field field-full">Employee<select name="employee_id" required>@foreach($people as $p)<option data-self="{{ (auth()->user()->hasRole('hr_admin') || \App\Domain\Workflows\WorkflowAccess::selfService(auth()->user(),$p->id)) ? 'true' : 'false' }}" @selected(old('employee_id',$checkin->employee_id ?? $checkout->employee_id ?? null)==$p->id) value="{{ $p->id }}">{{ $p->full_name }} · {{ $p->employee_number }}</option>@endforeach</select></label>
<label class="field field-full">Request type<select name="kind">@foreach(\App\Models\AttendanceCase::KINDS as $key=>$label)@continue(in_array($key,['schedule','leave_cancel']) || ($key==='late_in' && !config('company_policy.enabled')))<option value="{{ $key }}" @selected(old('kind',($checkin ?? null) ? 'missing_in' : (($checkout ?? null) ? 'missing_out' : 'correction'))===$key)>{{ $label }}</option>@endforeach</select></label>
<p id="attendance-request-help" class="field-full wf-rule" role="status"></p>
<label class="field field-full">Roster date<input type="date" name="work_date" required value="{{ old('work_date',($checkin ?? $checkout ?? null)?->work_date?->toDateString() ?? now('Asia/Jakarta')->toDateString()) }}"></label>
<label class="field field-full">Reason<textarea required name="reason" minlength="3" maxlength="2000" rows="3">{{ old('reason') }}</textarea></label>
<div class="field field-full"><label id="attendance-document-label" for="attendance-document">Supporting document (optional)</label>
<div class="mt-file-upload" data-file-upload>
<input id="attendance-document" class="mt-file-upload-input" type="file" name="document" accept="application/pdf,image/jpeg,image/png" aria-describedby="attendance-document-name attendance-document-help">
<label for="attendance-document" class="button button-outline mt-file-upload-trigger">@include('partials.icon',['name'=>'upload']) Choose file</label>
<span id="attendance-document-name" class="mt-file-upload-name" data-file-name aria-live="polite">No file chosen</span>
</div><small id="attendance-document-help">PDF, JPEG or PNG · up to 5 MB</small></div>
<label class="field" data-case-input="correction missing_in">Actual clock in · worksite local time<input type="datetime-local" name="claimed_in" value="{{ old('claimed_in') }}"></label>
<label class="field" data-case-input="correction missing_in missing_out">Actual clock out · worksite local time<input type="datetime-local" name="claimed_out" value="{{ old('claimed_out') }}"></label>
<label class="field field-full" data-case-input="correction missing_in missing_out">Unpaid break in minutes<input type="number" min="0" max="1440" name="unpaid_break_minutes" value="{{ old('unpaid_break_minutes',0) }}"></label>
<label class="wf-check field-full" data-case-input="rest_work oncall"><input type="checkbox" name="emergency" value="1" @checked(old('emergency'))><span>Emergency work · explain why advance approval was not possible</span></label>
</div><div class="wf-dialog-actions"><button class="button button-outline" type="button" data-close-dialog>Cancel</button><button class="button button-primary" type="submit">Submit request</button></div>
</form></dialog>
@endif
@forelse($cases as $case)
<section class="panel wf-history"><h2>{{ \App\Models\AttendanceCase::KINDS[$case->kind] }} · {{ $case->work_date->format('d M Y') }}</h2>
<p>{{ $case->employee->full_name }} · {{ $case->team->name }} · {{ ucfirst($case->status) }}{{ $case->emergency ? ' · Emergency' : '' }}</p><p>{{ $case->reason }}</p>
@if($case->document_path && \App\Domain\Workflows\WorkflowAccess::view(auth()->user(),$case->employee_id,$case->team_id))
<a href="{{ route('attendance.cases.document',$case) }}">Download supporting document</a>@endif
@if($case->kind === 'missing_in')<p>Manual entry · No device punches. Approval records both reported times.</p>@endif
@if($case->claimed_in)<p>Reported clock in: {{ $case->claimed_in->timezone($case->shift_assignment_id ? ($case->shift?->timezone ?? 'Asia/Jakarta') : 'Asia/Jakarta')->format('d M H:i T') }}</p>@endif
@if($case->claimed_out)<p>Reported checkout: {{ $case->claimed_out->timezone($case->shift?->timezone ?? 'Asia/Jakarta')->format('d M H:i T') }} · {{ $case->unpaid_break_minutes }} unpaid break min</p>@endif
@if($case->decision_note)<p>{{ $case->decision_note }}</p>@endif
@if($case->kind==='missing_out' && $case->status==='approved' && $case->requested_by===$case->decided_by)
<p><strong>Self-approved · Sole Team Lead</strong></p>
@endif
<details><summary>Request history</summary>@foreach($case->history as $event)<p>{{ ucfirst(str_replace('_',' ',$event->action)) }} · {{ $event->actor?->name ?? 'System' }} · {{ $event->created_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</p>@endforeach</details>
@php
$first=false;
$final=in_array($case->status,['pending','reviewed'],true) && \App\Domain\Workflows\WorkflowAccess::decideAttendance(auth()->user(),$case);
@endphp
@if($first || $final)
@if($case->requested_by===auth()->id())<p>You are the only active Team Lead for this shift. Self-approval is visible to HR and Executive.</p>@endif
<form method="POST" action="{{ route('attendance.cases.decide',$case) }}">@csrf
<label class="field">Decision note<input name="note" maxlength="1000"></label>
<button class="button button-primary" name="action" value="approve">Approve</button>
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
