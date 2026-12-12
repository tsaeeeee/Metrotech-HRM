<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>Activate account · Metrotech HRM</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/metrotech-favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('assets/hrm.css') }}?v=3">
    <link rel="stylesheet" href="{{ asset('assets/ems.css') }}?v=1">
</head>
<body class="login-body">
<main class="login-main">
    <div class="login-brand"><img class="login-logo" src="{{ asset('assets/metrotech-logo.png') }}" alt="Metrotech"><span>HRM</span></div>
    <section class="login-panel">
        <h1>Activate your HRM account</h1>
        <p class="access-muted">Hi {{ $user->name }}. Choose a password to activate your Metrotech employee login. The setup link can only be used once.</p>
        @if($errors->any())
            <div class="message error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        <form method="POST" action="{{ route('access.activate.submit', ['token' => $token]) }}" class="form-stack">
            @csrf
            <div class="field"><label for="password">New password</label>
                <input type="password" id="password" name="password" autocomplete="new-password" minlength="12" required>
                <small class="field-hint">At least 12 characters with upper and lowercase letters and a number.</small>
            </div>
            <div class="field"><label for="password_confirmation">Confirm password</label>
                <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" minlength="12" required>
            </div>
            <button type="submit" class="button button-primary button-full">Activate Account</button>
        </form>
    </section>
    <p class="login-footer">Metrotech Internal · Secure employee onboarding</p>
</main>
</body>
</html>
