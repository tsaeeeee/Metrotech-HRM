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
<section class="panel form-panel">
    @if($errors->any())
        <div class="message error" role="alert"><strong>Please check the form.</strong>
            <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ $editing ? route('employees.update', $employee) : route('employees.store') }}">
        @csrf
        @if($editing) @method('PATCH') @endif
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
            <div class="field field-full">
                <label for="work_email">Work Email</label>
                <input type="email" id="work_email" name="work_email" maxlength="255"
                       value="{{ old('work_email', $employee->work_email) }}" autocomplete="off" required>
            </div>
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
            <div class="field field-full">
                <label for="is_active">Status</label>
                <div class="toggle-row">
                    <input name="is_active" type="hidden" value="0">
                    <input name="is_active" id="is_active" type="checkbox" value="1"
                           @checked((bool) old('is_active', $employee->is_active ?? true))>
                    <label for="is_active">Active</label>
                </div>
            </div>
        </div>
        <div class="form-actions">
            <a class="button button-outline" href="{{ route('employees.index') }}">Cancel</a>
            <button class="button button-primary" type="submit">{{ $editing ? 'Save Changes' : 'Add Employee' }}</button>
        </div>
    </form>
    <p class="field-hint hint-section">Employee profiles do not automatically create login credentials or grant application roles.</p>
</section>
@endsection
