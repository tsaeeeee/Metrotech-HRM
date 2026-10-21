@extends('layouts.app')

@section('content')
<header class="page-header">
    <a href="{{ route('shift-assignments.edit', $assignment) }}" class="back-link">@include('partials.icon', ['name' => 'arrow-left']) Edit Assignment</a>
    <h1>Cancel Shift</h1>
</header>
<section class="panel form-panel">
    @if($errors->any())
        <div class="message error" role="alert">{{ $errors->first() }}</div>
    @endif
    <dl class="details">
        <div><dt>Employee</dt><dd>{{ $assignment->employee?->full_name }}</dd></div>
        <div><dt>Work Date</dt><dd>{{ $assignment->work_date->format('d M Y') }}</dd></div>
        <div><dt>Shift</dt><dd>{{ $assignment->shiftTemplate?->name }}</dd></div>
        <div><dt>Worksite</dt><dd>{{ $assignment->worksite?->name ?? 'Flexible' }}</dd></div>
    </dl>
    <p class="field-hint hint-section">This will mark the assignment Cancelled. It will remain in the roster and audit history. To reassign the same work date, edit the cancelled record.</p>
    <form method="POST" action="{{ route('shift-assignments.cancel', $assignment) }}" class="form-actions">
        @csrf
        <a class="button button-outline" href="{{ route('shift-assignments.edit', $assignment) }}">Keep Shift</a>
        <button type="submit" class="button button-danger">Confirm Cancellation</button>
    </form>
</section>
@endsection
