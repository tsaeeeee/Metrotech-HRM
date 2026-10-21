@extends('layouts.app')

@section('content')
@php $editing = $assignment->exists; @endphp
<header class="page-header">
    <a href="{{ route('shift-assignments.index') }}" class="back-link">@include('partials.icon', ['name' => 'arrow-left']) Schedule Details</a>
    <h1>{{ $title }}</h1>
</header>
<section class="panel form-panel">
    @if($errors->any())
        <div class="message error" role="alert"><strong>Could not schedule shift.</strong>
            <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif
    @if($editing && $assignment->status === 'cancelled')
        <div class="message warning" role="status">This assignment was cancelled. Saving will restore it as Scheduled after validation.</div>
    @endif
    <form method="POST" action="{{ $editing ? route('shift-assignments.update', $assignment) : route('shift-assignments.store') }}">
        @csrf
        @if($editing) @method('PATCH') @endif
        <div class="form-grid">
            <div class="field field-full">
                <label for="employee_id">Employee & Assigned Team</label>
                <div class="select-wrap">
                    <select name="employee_id" id="employee_id" required @if($editing) disabled @endif>
                        <option value="">Select Employee</option>
                        @foreach($employees as $employee)
                            <option value="{{ $employee->id }}" @selected((int) old('employee_id', $assignment->employee_id) === $employee->id)>
                                {{ $employee->full_name }} ({{ $employee->employee_number }}) — {{ $employee->currentMembership?->team?->name ?? 'Unassigned' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @if($editing)
                    <input type="hidden" name="employee_id" value="{{ $assignment->employee_id }}">
                @endif
            </div>
            <div class="field">
                <label for="work_date">Work Date</label>
                <input name="work_date" id="work_date" type="date" required
                       value="{{ old('work_date', $editing ? $assignment->work_date->format('Y-m-d') : now('Asia/Jakarta')->format('Y-m-d')) }}"
                       @if($editing) readonly @endif>
            </div>
            <div class="field">
                <label for="shift_template_id">Shift Template</label>
                <div class="select-wrap">
                    <select name="shift_template_id" id="shift_template_id" required>
                        <option value="">Select Shift</option>
                        @foreach($templates as $template)
                            <option value="{{ $template->id }}" @selected((int) old('shift_template_id', $assignment->shift_template_id) === $template->id)>
                                {{ $template->name }} ({{ $template->start_time }}–{{ $template->end_time }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="field field-full">
                <label for="worksite_id">Worksite (MS Team required)</label>
                <div class="select-wrap">
                    <select name="worksite_id" id="worksite_id">
                        <option value="">Flexible / No Worksite</option>
                        @foreach($worksites as $worksite)
                            <option value="{{ $worksite->id }}" @selected((int) old('worksite_id', $assignment->worksite_id) === $worksite->id)>
                                {{ $worksite->name }} — {{ $worksite->timezone }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <small class="field-hint">MS: choose an active worksite. Mobile: leave blank. Shift times use the worksite timezone (Mobile: WIB).</small>
            </div>
        </div>
        <div class="form-actions">
            @if($editing && $assignment->status === 'scheduled')
                <a class="button button-danger-outline" href="{{ route('shift-assignments.confirm-cancel', $assignment) }}">Cancel Shift</a>
            @endif
            <a class="button button-outline" href="{{ route('shift-assignments.index', ['week' => $editing ? $assignment->work_date->format('Y-m-d') : null]) }}">Back</a>
            <button type="submit" class="button button-primary">{{ $editing ? 'Save Assignment' : 'Assign Shift' }}</button>
        </div>
    </form>
</section>
@endsection
