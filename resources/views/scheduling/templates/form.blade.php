@extends('layouts.app')

@section('content')
@php $editing = $template->exists; @endphp
<header class="page-header">
    <a href="{{ route('shift-templates.index') }}" class="back-link">@include('partials.icon', ['name' => 'arrow-left']) Shift Templates</a>
    <h1>{{ $title }}</h1>
</header>
<section class="panel form-panel">
    @if($errors->any())
        <div class="message error" role="alert"><strong>Please check the form.</strong>
            <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif
    <form method="POST" action="{{ $editing ? route('shift-templates.update', $template) : route('shift-templates.store') }}">
        @csrf
        @if($editing) @method('PATCH') @endif
        <div class="form-grid">
            <div class="field">
                <label for="code">Shift Code</label>
                <input id="code" name="code" type="text" maxlength="32" pattern="[A-Z0-9_-]+"
                       placeholder="MS_NIGHT" value="{{ old('code', $template->code) }}" required>
            </div>
            <div class="field">
                <label for="name">Shift Name</label>
                <input id="name" name="name" type="text" maxlength="120"
                       placeholder="Night Shift" value="{{ old('name', $template->name) }}" required>
            </div>
            <div class="field">
                <label for="start_time">Start Time</label>
                <input id="start_time" name="start_time" type="time" step="60"
                       value="{{ old('start_time', $template->start_time) }}" required>
            </div>
            <div class="field">
                <label for="end_time">End Time</label>
                <input id="end_time" name="end_time" type="time" step="60"
                       value="{{ old('end_time', $template->end_time) }}" required>
            </div>
            <div class="field field-full">
                <label for="is_active">Status</label>
                <div class="toggle-row">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" id="is_active" name="is_active" value="1"
                           @checked((bool) old('is_active', $template->is_active ?? true))>
                    <label for="is_active">Active</label>
                </div>
            </div>
        </div>
        <div class="form-actions">
            <a href="{{ route('shift-templates.index') }}" class="button button-outline">Cancel</a>
            <button type="submit" class="button button-primary">{{ $editing ? 'Save Changes' : 'Add Shift Template' }}</button>
        </div>
    </form>
</section>
@endsection
