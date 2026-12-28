@extends('layouts.app')

@section('content')
@php
    $editing = $employee->exists;
    $currentTeamId = $employee->currentMembership?->team_id;
@endphp
<header class="page-header">
    <a href="{{ route('employees.index') }}" class="back-link">@include('partials.icon', ['name' => 'arrow-left']) Employees</a>
    <h1>{{ $title }}</h1>
</header>
@if($editing && auth()->user()->hasRole('hr_admin'))
    @php $pilot = DB::table('employee_face_profiles')->where('employee_id', $employee->id)->first(['id','enrolled_at','authorized_until']); @endphp
    @if($pilot || config('attendance.face_pilot'))
        <form method="post" class="panel form-panel" action="{{ route('face.manage', $employee) }}">
            @csrf
            <strong>Face verification pilot</strong>
            @if($pilot)
                <p>{{ $pilot->enrolled_at ? 'Registered' : 'Registration window ends '.$pilot->authorized_until.' UTC' }}</p>
                @if(\App\Domain\Attendance\FacePilot::trialAccount($employee))
                    <input type="hidden" name="profile_id" value="{{ $pilot->id }}">
                    <p>Confirm identity and consent before replacing the test participant’s template.</p>
                    <button class="button button-outline" name="action" value="reset" onclick="return confirm('Delete this face template and open registration for 15 minutes?')">Reset and authorize</button>
                @endif
                <button class="button button-outline" name="action" value="revoke" onclick="return confirm('Delete this face template and restore photo attendance?')">End pilot</button>
            @else
                <p>Check identity in person and confirm voluntary participation. Photo attendance remains available until registration.</p>
                <button class="button button-outline" name="action" value="authorize">Authorize for 15 minutes</button>
            @endif
        </form>
    @endif
@endif
<section class="panel form-panel employee-profile">
    @if($errors->any())
        <div class="message error" role="alert"><strong>Please check the form.</strong>
            <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ $editing ? route('employees.update', $employee) : route('employees.store') }}">
        @csrf
        @if($editing) @method('PATCH') @endif
        <fieldset><legend>Employee details</legend>
        <div class="form-grid">
            <div class="field">
                <label for="employee_number">Employee ID</label>
                <input type="text" id="employee_number" name="employee_number" maxlength="32"
                       pattern="[A-Z0-9_-]+" value="{{ old('employee_number', $employee->employee_number) }}"
                       placeholder="MTG0001" required>
            </div>
            <div class="field">
                <label for="full_name">Full Name</label>
                <input type="text" id="full_name" name="full_name" maxlength="120"
                       value="{{ old('full_name', $employee->full_name) }}" required>
            </div>
            <div class="field">
                <label for="work_email">Work Email</label>
                <input type="email" id="work_email" name="work_email" maxlength="255"
                       value="{{ old('work_email', $employee->work_email) }}" autocomplete="off" required>
            </div>
            <div class="field">
                <label for="region">Region</label>
                <input id="region" name="region" type="text" maxlength="100" value="{{ old('region', $employee->region) }}">
            </div>
        </div>
        </fieldset>
        <fieldset><legend>Employment</legend>
        <div class="form-grid">
            <div class="field">
                <label for="position_id">Division → Department → Position</label>
                <div class="select-wrap">
                    <select name="position_id" id="position_id" required>
                        <option value="">Select Position</option>
                        @foreach($positions as $position)
                            <option value="{{ $position->id }}"
                                @selected((int) old('position_id', $employee->position_id) === $position->id)>
                                {{ $position->division?->name ?? 'General' }} → {{ $position->department?->name ?? 'Unknown Department' }} → {{ $position->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="team_id">Assigned Team</label>
                <div class="select-wrap">
                    <select name="team_id" id="team_id">
                        <option value="">No Team</option>
                        @foreach($teams as $team)
                            <option value="{{ $team->id }}"
                                @selected((int) old('team_id', $currentTeamId) === $team->id)>
                                {{ $team->name }} — {{ strtoupper($team->policy_type) }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="employment_started_on">Employment start date</label>
                <input type="date" id="employment_started_on" name="employment_started_on" max="{{ now('Asia/Jakarta')->toDateString() }}" value="{{ old('employment_started_on', $employee->employment_started_on?->toDateString()) }}">
            </div>
            <div class="field">
                <label for="joining_year">Joining year (if date unknown)</label>
                <input id="joining_year" name="joining_year" type="number" inputmode="numeric" min="1900"
                       max="{{ now('Asia/Jakarta')->year }}" value="{{ old('joining_year', $employee->joining_year) }}"
                       placeholder="{{ $employee->employment_started_on?->year ?? 'YYYY' }}">
            </div>
        </div>
        </fieldset>
        <fieldset><legend>Contact &amp; identity <small>HR only</small></legend>
        <div class="form-grid">
            <div class="field">
                <label for="phone_number">Phone number</label>
                <input id="phone_number" name="phone_number" type="tel" autocomplete="off" maxlength="16"
                       value="{{ old('phone_number', $employee->phone_number) }}">
            </div>
            <div class="field">
                <div class="ktp-heading">
                    <label for="ktp_number">KTP number</label>
                    @if($employee->ktp_number)
                        <label class="ktp-remove"><input type="checkbox" name="remove_ktp" value="1"> Remove saved KTP</label>
                    @endif
                </div>
                <input id="ktp_number" name="ktp_number" type="text" inputmode="numeric" maxlength="16"
                       pattern="[0-9]{16}" autocomplete="off" placeholder="{{ $employee->ktp_number ? '•••• •••• •••• '.substr($employee->ktp_number, -4) : '16 digits' }}">
                @if($errors->any())
                    <span class="field-hint">To set a new KTP, re-enter all 16 digits.</span>
                @endif
            </div>
            <div class="field">
                <label for="emergency_contact">Emergency contact</label>
                <input type="text" name="emergency_contact" id="emergency_contact" maxlength="120" autocomplete="off"
                       placeholder="Name or relationship" value="{{ old('emergency_contact', $employee->emergency_contact) }}">
            </div>
            <div class="field">
                <label for="emergency_phone">Emergency phone</label>
                <input type="tel" name="emergency_phone" id="emergency_phone" maxlength="16" autocomplete="off"
                       value="{{ old('emergency_phone', $employee->emergency_phone) }}">
            </div>
        </div>
        </fieldset>
        <div class="employee-access-note">
                <div class="toggle-row">
                    <input name="is_active" type="hidden" value="0">
                    <input name="is_active" id="is_active" type="checkbox" value="1"
                           @checked((bool) old('is_active', $employee->is_active ?? true))>
                    <label for="is_active">Active</label>
                </div>
                @if($employee->activation_deferred && !$employee->user_id)
                    <span>Imported profile. Create an account in User Access when ready.</span>
                @elseif(!$employee->user_id)
                    <span>Saving an active profile queues an activation email.</span>
                @endif
        </div>
        <div class="form-actions">
            <a class="button button-outline" href="{{ route('employees.index') }}">Cancel</a>
            <button class="button button-primary" type="submit">{{ $editing ? 'Save Changes' : 'Add Employee' }}</button>
        </div>
    </form>
</section>
@endsection
