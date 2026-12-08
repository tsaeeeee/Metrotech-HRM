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
    <div class="profile-footer"><a class="button button-outline" href="{{ route('my.schedule') }}">View My Schedule @include('partials.icon', ['name' => 'arrow-right'])</a></div>
</section>
@endif
@endsection
