<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="referrer" content="no-referrer"><title>Reset Password · Metrotech HRM</title><link rel="stylesheet" href="{{ asset('assets/hrm.css') }}?v=12"><link rel="stylesheet" href="{{ asset('assets/calendar.css') }}?v=1"></head>
<body class="login-page"><main class="panel reset-password-panel"><h1>Set New Password</h1><p>{{ $email }}</p>
@if($errors->any())<div class="message error" role="alert">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('password.update') }}" class="form-stack">@csrf
    <input type="hidden" name="email" value="{{ $email }}"><input type="hidden" name="token" value="{{ $token }}">
    <label>New password<input type="password" name="password" minlength="12" autocomplete="new-password" required></label>
    <label>Confirm new password<input type="password" name="password_confirmation" minlength="12" autocomplete="new-password" required></label>
    <p>Use at least 12 characters with uppercase, lowercase, and numbers.</p>
    <button class="button button-primary">Save Password</button>
</form></main></body></html>
