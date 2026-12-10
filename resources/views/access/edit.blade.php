@extends('layouts.app')

@section('content')
<header class="page-header">
    <a class="back-link" href="{{ route('access.index') }}">@include('partials.icon', ['name' => 'arrow-left']) User Access</a>
    <h1>Employee Access</h1>
</header>
<div class="access-columns">
    <section class="panel form-panel">
        <div class="access-person">
            <span class="account-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($employee->full_name, 0, 1)) }}</span>
            <div><h2>{{ $employee->full_name }}</h2><p>{{ $employee->employee_number }} · {{ $employee->work_email }}</p></div>
        </div>

        @if($errors->any())
            <div class="message error" role="alert"><strong>Unable to save access.</strong>
                <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @if(session('success')) <div class="message success" role="status">{{ session('success') }}</div> @endif
        @if(session('activation_url'))
            <div class="invite-reveal" role="status">
                <strong>One-time activation link</strong>
                <p>This URL is displayed once. Copy and share privately with the intended employee. Expires in 24 hours. Do not paste into public chats or tickets.</p>
                <div class="field"><label for="activation-link">Activation URL</label>
                    <input type="text" id="activation-link" readonly value="{{ session('activation_url') }}" autocomplete="off" onfocus="this.select()">
                </div>
            </div>
        @endif

        @if(!$employee->user)
            @if(!$employee->is_active)
                <p class="message warning">Activate the employee profile before creating login access.</p>
            @else
                <h2 class="access-section-title">Provision new login</h2>
                <form method="POST" action="{{ route('access.provision', $employee) }}">
                    @csrf
                    <div class="form-stack">
                        <div class="field"><label for="role">Account role</label>
                            <div class="select-wrap">
                                <select data-access-role name="role" id="role" required>
                                    <option value="employee" @selected(old('role') === 'employee')>Employee</option>
                                    <option value="team_lead" @selected(old('role') === 'team_lead')>Team Lead</option>
                                    <option value="executive" @selected(old('role') === 'executive')>Executive</option>
                                </select>
                            </div>
                        </div>
                        <fieldset class="access-team-fieldset" data-access-teams @if(old('role', $employee->user?->role ?? 'employee') !== 'team_lead') hidden disabled @endif>
                            <legend>Teams managed</legend>
                            <div class="access-team-options">
                                @forelse($teams as $team)
                                    <label><input type="checkbox" name="teams[]" value="{{ $team->id }}" @checked(in_array($team->id, old('teams', [])))> {{ $team->name }} <span>({{ strtoupper($team->policy_type) }})</span></label>
                                @empty
                                    <p class="access-muted">No active teams configured.</p>
                                @endforelse
                            </div>
                        </fieldset>
                        <div class="form-actions"><button type="submit" class="button button-primary">Create Login & Send Activation Email</button></div>
                    </div>
                </form>
            @endif
        @else
            <h2 class="access-section-title">Login permissions</h2>
            <a class="text-link" href="{{ route('access.passwords', ['q'=>$employee->user->email]) }}">Reset Password</a>
            <p class="access-muted">User ID #{{ $employee->user->id }} · {{ $employee->user->is_active ? 'Active' : 'Inactive / awaiting setup' }}</p>
            @if($invitation = $employee->user->activationInvitation)
                <p class="message" role="status">Activation email: <strong>{{ str_replace('_', ' ', $invitation->delivery_status ?? 'not sent') }}</strong>.
                @if(in_array($invitation->delivery_status, ['sending','uncertain'], true)) Check the inbox before sending a replacement.
                @elseif($invitation->delivery_status === 'configuration_required') Configure the gateway or SMTP mailer, then send a new activation email.
                @elseif($invitation->delivery_status === 'queued') Waiting for the notification worker.
                @endif
                </p>
            @endif
            <form method="POST" action="{{ route('access.update', $employee) }}">
                @csrf @method('PATCH')
                <div class="form-stack">
                    <div class="field">
                        <label for="role">Account role</label>
                        <div class="select-wrap"><select data-access-role name="role" id="role">
                            <option value="employee" @selected(old('role', $employee->user->role) === 'employee')>Employee</option>
                            <option value="team_lead" @selected(old('role', $employee->user->role) === 'team_lead')>Team Lead</option>
                            <option value="executive" @selected(old('role', $employee->user->role) === 'executive')>Executive</option>
                        </select></div>
                    </div>
                    <fieldset class="access-team-fieldset" data-access-teams @if(old('role', $employee->user?->role ?? 'employee') !== 'team_lead') hidden disabled @endif>
                        <legend>Teams managed</legend>
                        <div class="access-team-options">
                            @forelse($teams as $team)
                                <label><input type="checkbox" name="teams[]" value="{{ $team->id }}" @checked(in_array($team->id, old('teams', $employee->user->leadTeams->pluck('id')->all())))> {{ $team->name }} <span>({{ strtoupper($team->policy_type) }})</span></label>
                            @empty
                                <p class="access-muted">No active teams configured.</p>
                            @endforelse
                        </div>
                    </fieldset>
                    <div class="toggle-row">
                        <input type="hidden" name="is_active" value="0">
                        <input id="is_active" type="checkbox" name="is_active" value="1" @checked(old('is_active', $employee->user->is_active))>
                        <label for="is_active">Login enabled</label>
                    </div>
                    <div class="form-actions"><button type="submit" class="button button-primary">Save Access</button></div>
                </div>
            </form>
            @unless($employee->user->is_active)
                @if($employee->is_active)
                    <form method="POST" action="{{ route('access.renew', $employee) }}" class="access-renew">
                        @csrf
                        <button class="button button-outline" type="submit">Send New Activation Email</button>
                        <small>Invalidates previous invitation. Only for disabled or pending accounts.</small>
                    </form>
                @endif
            @endunless
        @endif
    </section>
    <details class="panel access-help access-help-collapsible">
        <summary>@include('partials.icon', ['name' => 'shield']) Role permissions</summary>
        <div class="access-help-body">
            <p><strong>Employee</strong> — own profile, schedule and attendance.</p>
            <p><strong>Team Lead</strong> — own workspace plus assigned team rosters and attendance.</p>
            <p><strong>Executive</strong> — payroll approval and company reports. Leave and attendance approval follow the assigned team reviewers.</p>
            <p><strong>HR / Admin</strong> — manages user access. Password and invitation secrets are not stored in audit logs.</p>
            <p>Disabling access revokes sessions without deleting employee or shift history.</p>
        </div>
    </details>
</div>
<script defer src="{{ asset('assets/access.js') }}?v=1"></script>
@endsection

