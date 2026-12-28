@extends('layouts.app')

@section('content')
<header class="page-header"><h1>My Profile</h1></header>
@if(!$employee)
    <div class="message warning">Your login is not linked to an employee profile. Contact HR to complete onboarding.</div>
@else
<section class="panel access-profile-panel">
    <div class="access-person">
        <span class="account-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($employee->full_name, 0, 1)) }}</span>
        <div><h2>{{ $employee->full_name }}</h2><p>{{ $employee->employee_number }} · {{ $employee->work_email }}</p></div>
    </div>
    <dl class="details">
        <div><dt>Department</dt><dd>{{ $employee->position?->department?->name ?? '—' }} · {{ $employee->position?->division?->name ?? '—' }}</dd></div>
        <div><dt>Position</dt><dd>{{ $employee->position?->name ?? '—' }}</dd></div>
        <div><dt>Team</dt><dd>{{ $employee->currentMembership?->team?->name ?? 'Unassigned' }}</dd></div>
        <div><dt>Policy</dt><dd>{{ $employee->currentMembership?->team?->policyLabel() ?? '—' }}</dd></div>
        <div><dt>Status</dt><dd><span class="status {{ $employee->is_active ? 'status-ok' : '' }}">{{ $employee->is_active ? 'Active' : 'Inactive' }}</span></dd></div>
    </dl>
    @if($profile = \App\Domain\Attendance\FacePilot::profile($employee))
        <section class="panel form-panel">
            <h2>Face verification pilot</h2>
            @if($profile->enrolled_at)
                <p>Registered · Ask HR to remove the template and return to photo attendance at any time.</p>
            @elseif($profile->authorized_until > now()->toDateTimeString())
                <p>Optional pilot for attendance only. We store one encrypted template until HR ends the pilot. Camera frames are discarded. Verification results, device category and punch GPS are recorded. Ask HR for deletion or keep using photo attendance.</p>
                <label><input id="face-accept" type="checkbox"> I choose to participate.</label>
                <video hidden playsinline muted autoplay id="face-preview" style="display:block;width:min(100%,320px);transform:scaleX(-1)"></video>
                <p id="face-help" role="status"></p>
                <button id="face-register" type="button" class="button button-primary" data-token="{{ csrf_token() }}" data-challenge="{{ route('face.challenge') }}" data-enroll="{{ route('face.enroll') }}">Register face</button>
                <link rel="stylesheet" href="{{ asset('assets/face-guide.css') }}?v=2">
                <script type="module" src="{{ asset('assets/face-pilot.js') }}?v=4"></script>
            @else
                <p>Registration expired. Ask HR to reopen it.</p>
            @endif
        </section>
    @endif
    <div class="profile-footer"><a class="button button-outline" href="{{ route('my.schedule') }}">View My Schedule @include('partials.icon', ['name' => 'arrow-right'])</a></div>
</section>
@endif
@endsection
