@extends('layouts.app')

@section('content')
    <header class="page-header">
        <h1>{{ $title }}</h1>
        <span class="page-area">{{ $area }}</span>
    </header>

    <div class="columns">
        <section class="panel" aria-labelledby="access-title">
            <div class="panel-heading">
                <h2 id="access-title">Account access</h2>
            </div>
            <dl class="details">
                <div><dt>Name</dt><dd>{{ auth()->user()->name }}</dd></div>
                <div><dt>Email</dt><dd>{{ auth()->user()->email }}</dd></div>
                <div><dt>System role</dt><dd>{{ \App\Support\Roles::label($role) }}</dd></div>
                <div><dt>Account status</dt><dd><span class="status status-ok">Active</span></dd></div>
            </dl>
        </section>

        <section class="panel" aria-labelledby="modules-title">
            <div class="panel-heading">
                <h2 id="modules-title">Modules</h2>
            </div>
            <table class="module-table">
                <thead><tr><th>Module</th><th>Status</th></tr></thead>
                <tbody>
                    <tr><td>Account & dashboard</td><td><span class="status status-ok">Available</span></td></tr>
                    @if ($role === \App\Support\Roles::EXECUTIVE)
                        <tr><td>Executive activity & approvals</td><td><span class="status">Planned</span></td></tr>
                        <tr><td>Company reports</td><td><span class="status">Planned</span></td></tr>
                    @elseif ($role === \App\Support\Roles::HR_ADMIN)
                        <tr><td>Employees & organization</td><td><span class="status">Planned</span></td></tr>
                        <tr><td>Worksites & scheduling</td><td><span class="status">Planned</span></td></tr>
                        <tr><td>Timesheet review</td><td><span class="status">Planned</span></td></tr>
                    @elseif ($role === \App\Support\Roles::TEAM_LEAD)
                        <tr><td>My team scheduling</td><td><span class="status">Planned</span></td></tr>
                        <tr><td>Attendance exceptions</td><td><span class="status">Planned</span></td></tr>
                    @else
                        <tr><td>Clock In / Clock Out</td><td><span class="status">Planned</span></td></tr>
                        <tr><td>My schedule</td><td><span class="status">Planned</span></td></tr>
                    @endif
                </tbody>
            </table>
        </section>
    </div>
@endsection
