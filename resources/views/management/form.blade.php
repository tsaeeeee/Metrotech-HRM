@extends('layouts.app')

@section('content')
@php
    $plural = $kind . 's';
    $editing = $record->exists;
    $selectedActive = old('is_active', $record->is_active ?? true);
@endphp
<header class="page-header">
    <a href="{{ route($plural . '.index') }}" class="back-link">@include('partials.icon', ['name' => 'arrow-left']) {{ ucfirst($plural) }}</a>
    <h1>{{ $title }}</h1>
</header>

<div class="panel form-panel">
    @if ($errors->any())
        <div class="message error" role="alert">
            <strong>Please review the highlighted fields.</strong>
            <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ $editing ? route($plural . '.update', $record) : route($plural . '.store') }}">
        @csrf
        @if($editing) @method('PATCH') @endif

        <div class="form-grid">
            @if ($kind === 'department')
                <div class="field field-full">
                    <label for="division_id">Division</label>
                    <div class="select-wrap">
                        <select id="division_id" name="division_id" required>
                            <option value="">Select Division</option>
                            @foreach($divisions as $division)
                                <option value="{{ $division->id }}" @selected((string)old('division_id',$record->division_id)===(string)$division->id)>{{ $division->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if($divisions->isEmpty())<span class="field-hint">Create a Division before adding a Department.</span>@endif
                </div>
                <div class="field">
                    <label for="code">Department Code</label>
                    <input id="code" name="code" type="text" value="{{ old('code', $record->code) }}"
                           pattern="[A-Z0-9_-]+" maxlength="32" placeholder="OPERATIONS" required>
                </div>
                <div class="field">
                    <label for="name">Department Name</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $record->name) }}"
                           maxlength="120" placeholder="Operations" required>
                </div>
            @elseif ($kind === 'division')
                <div class="field">
                    <label for="name">Division Name</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $record->name) }}" maxlength="120" required>
                </div>
            @elseif ($kind === 'position')
                <div class="field field-full"><label for="department_id">Division → Department</label>
                    <select id="department_id" name="department_id" required><option value="">Select Department</option>
                    @foreach($departments as $department)<option value="{{ $department->id }}" @selected((string)old('department_id',$record->department_id)===(string)$department->id)>{{ $department->division?->name }} → {{ $department->name }}</option>@endforeach
                    </select>
                    @if($departments->isEmpty())<span class="field-hint">Create an active Department under a Division first.</span>@endif
                </div>
                <div class="field field-full"><label for="name">Position Name</label><input id="name" name="name" value="{{ old('name',$record->name) }}" maxlength="120" required></div>
            @else
                <div class="field">
                    <label for="code">Worksite Code</label>
                    <input id="code" name="code" type="text" value="{{ old('code', $record->code) }}"
                           pattern="[A-Z0-9_-]+" maxlength="32" placeholder="SITE_JKT01" required>
                </div>
                <div class="field">
                    <label for="name">Worksite Name</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $record->name) }}" maxlength="140" required>
                </div>
                <div class="field field-full">
                    <label for="address">Address</label>
                    <textarea id="address" name="address" rows="2" maxlength="300">{{ old('address', $record->address) }}</textarea>
                </div>
                <div class="field">
                    <label for="latitude">Latitude</label>
                    <input id="latitude" name="latitude" type="number" min="-90" max="90" step="any"
                           value="{{ old('latitude', $record->latitude) }}" required>
                </div>
                <div class="field">
                    <label for="longitude">Longitude</label>
                    <input id="longitude" name="longitude" type="number" min="-180" max="180" step="any"
                           value="{{ old('longitude', $record->longitude) }}" required>
                </div>
                <div class="field field-full worksite-picker" data-worksite-picker>
                    <div class="worksite-map-toolbar">
                        <strong>Pick a point</strong>
                        <div>
                            <button type="button" class="button button-outline" id="worksite-locate">My location</button>
                            <button type="button" class="button button-outline" id="worksite-pick-center" disabled>Use map centre</button>
                        </div>
                    </div>
                    <div id="worksite-map" aria-label="Worksite location picker" tabindex="0"></div>
                    <p id="worksite-map-status" role="status">Click the map or drag the pin.</p>
                </div>
                <div class="field">
                    <label for="geofence_radius_m">Allowed Radius (m)</label>
                    <input id="geofence_radius_m" name="geofence_radius_m" type="number" min="{{ config('company_policy.enabled') ? 1 : 50 }}" max="{{ config('company_policy.enabled') ? 30 : 1000 }}"
                           value="{{ old('geofence_radius_m', config('company_policy.enabled') ? min(30,$record->geofence_radius_m) : $record->geofence_radius_m) }}" required>
                </div>
                <div class="field">
                    <label for="max_accuracy_m">Maximum GPS Error (m)</label>
                    <input id="max_accuracy_m" name="max_accuracy_m" type="number" min="10" max="500"
                           value="{{ old('max_accuracy_m', $record->max_accuracy_m) }}" required>
                </div>
                <div class="field">
                    <label for="timezone">Timezone</label>
                    <div class="select-wrap">
                        <select name="timezone" id="timezone" required>
                            @foreach(['Asia/Jakarta'=>'WIB — Jakarta','Asia/Makassar'=>'WITA — Makassar','Asia/Jayapura'=>'WIT — Jayapura'] as $timezone => $label)
                                <option value="{{ $timezone }}" @selected(old('timezone', $record->timezone) === $timezone)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif
            <div class="field field-full">
                <label for="is_active">Status</label>
                <div class="toggle-row">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" id="is_active" name="is_active" value="1" @checked((bool) $selectedActive)>
                    <label for="is_active">Active</label>
                </div>
            </div>
        </div>
        <div class="form-actions">
            <a href="{{ route($plural . '.index') }}" class="button button-outline">Cancel</a>
            <button type="submit" class="button button-primary">{{ $editing ? 'Save Changes' : 'Add ' . ucfirst($kind) }}</button>
        </div>
    </form>
</div>
@if($kind === 'worksite')
<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@6.15.0/dist/maplibre-gl.css">
<script type="module" src="{{ asset('assets/worksite-map.js') }}?v=3"></script>
@endif
@endsection
