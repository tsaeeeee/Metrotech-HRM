@extends('layouts.app')
@section('content')
<div class="panel account-panel">
    <div class="panel-heading"><h2>Password Reset</h2><a class="text-link" href="{{ route('access.index') }}">User Access</a></div>
    <div class="calendar-content">
        @if(session('success'))<p class="message success" role="status">{{ session('success') }}</p>@endif
        @if($errors->any())<div class="message error" role="alert">{{ $errors->first() }}</div>@endif
        @if(session('password_reset_url'))
            <label for="reset-link">One-time reset link — share privately with the account owner</label>
            <input class="reset-link" id="reset-link" readonly value="{{ session('password_reset_url') }}" onclick="this.select()">
        @endif
        <form method="GET" class="account-filter"><div class="field"><label for="account-search">Find account</label><input id="account-search" name="q" value="{{ request('q') }}" maxlength="120" placeholder="Name or email"></div><button class="button button-outline">Search</button></form>
    </div>
    <div class="table-scroll"><table class="module-table"><thead><tr><th>Account</th><th>Role</th><th>Action</th></tr></thead><tbody>
        @foreach($users as $user)
        <tr><td><strong>{{ $user->name }}</strong><div class="row-secondary">{{ $user->email }}</div></td><td>{{ \App\Support\Roles::label($user->role) }}<div class="row-secondary">{{ $user->is_active ? 'Active' : 'Disabled' }}</div></td>
            <td><button type="button" class="button button-outline" data-open-dialog="reset-{{ $user->id }}">Reset Password</button>
                <dialog id="reset-{{ $user->id }}" class="calendar-dialog">
                    <form method="POST" action="{{ route('access.passwords.issue',$user) }}" class="form-stack">@csrf
                        <div class="calendar-inline"><h2>Reset Password</h2><button type="button" class="button button-outline" data-close-dialog aria-label="Close">×</button></div>
                        <p>{{ $user->name }} · {{ $user->email }}</p>
                        <p>Create a one-time link. The account owner chooses their new password; existing sessions end when the reset is completed.</p>
                        <label>Your Administrator password<input type="password" name="current_password" autocomplete="current-password" required></label>
                        <label><input type="checkbox" name="send_email" value="1"> Also email the reset link</label>
                        <button class="button button-primary">Create Reset Link</button>
                    </form>
                </dialog>
            </td></tr>
        @endforeach
    </tbody></table></div>
    <div class="calendar-inline calendar-content">
        @if($users->previousPageUrl())<a href="{{ $users->previousPageUrl() }}">Previous</a>@endif
        <span>Page {{ $users->currentPage() }} of {{ $users->lastPage() }}</span>
        @if($users->nextPageUrl())<a href="{{ $users->nextPageUrl() }}">Next</a>@endif
    </div>
</div>
<script defer src="{{ asset('assets/calendar.js') }}?v=2"></script>
@endsection
