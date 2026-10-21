@extends('layouts.app')

@section('content')
@php $editing = $team->exists; @endphp
<header class="page-header">
    <a href="{{ route('teams.index') }}" class="back-link">@include('partials.icon', ['name' => 'arrow-left']) Teams</a>
    <h1>{{ $title }}</h1>
</header>
<section class="panel form-panel">
    @if($errors->any())
        <div class="message error" role="alert"><strong>Please check the form.</strong>
            <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ $editing ? route('teams.update', $team) : route('teams.store') }}">
        @csrf
        @if($editing) @method('PATCH') @endif
        <div class="form-grid">
            <div class="field">
                <label for="code">Team Code</label>
                <input id="code" name="code" type="text" maxlength="32" pattern="[A-Z0-9_-]+"
                       placeholder="MS_TEAM" value="{{ old('code', $team->code) }}" required>
            </div>
            <div class="field">
                <label for="name">Team Name</label>
                <input id="name" name="name" type="text" maxlength="120"
                       placeholder="Managed Services" value="{{ old('name', $team->name) }}" required>
            </div>
            <div class="field field-full">
                <label for="policy_type">Attendance Policy</label>
                <div class="select-wrap">
                    <select id="policy_type" name="policy_type" required>
                        <option value="">Select Policy</option>
                        <option value="ms" @selected(old('policy_type', $team->policy_type) === 'ms')>MS Team — Assigned Worksite</option>
                        <option value="mobile" @selected(old('policy_type', $team->policy_type) === 'mobile')>Mobile Team — Flexible Location</option>
                    </select>
                </div>
                <small class="field-hint">Policy cannot be changed after the team has had employee assignments.</small>
            </div>
            <div class="field field-full">
                <label for="is_active">Status</label>
                <div class="toggle-row">
                    <input type="hidden" name="is_active" value="0">
                    <input id="is_active" name="is_active" type="checkbox" value="1" @checked((bool) old('is_active', $team->is_active ?? true))>
                    <label for="is_active">Active</label>
                </div>
            </div>
        </div>
        <div class="form-actions">
            <a class="button button-outline" href="{{ route('teams.index') }}">Cancel</a>
            <button class="button button-primary" type="submit">{{ $editing ? 'Save Changes' : 'Add Team' }}</button>
        </div>
    </form>
</section>
@endsection
