<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0c2854">
    <title>Sign in | {{ config('app.name') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/metrotech-favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('assets/hrm.css') }}?v=3">
    <link rel="stylesheet" href="{{ asset('assets/ems.css') }}?v=1">
</head>
<body class="login-body">
    <main class="login-main">
        <div class="login-brand">
            <img src="{{ asset('assets/metrotech-logo.png') }}" alt="Metrotech" class="login-logo">
            <span>HRM</span>
        </div>

        <div class="login-panel">
            <h1>Sign in</h1>

            @if (session('success'))
                <div class="message success" role="status">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div class="message error" role="alert">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('login.submit') }}" class="form-stack">
                @csrf
                <div class="field">
                    <label for="email">Work email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}"
                           autocomplete="username" inputmode="email" required autofocus maxlength="255">
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <input id="password" name="password" type="password"
                           autocomplete="current-password" required>
                </div>

                <button type="submit" class="button button-primary button-full">Sign in</button>
            </form>
            @if(\App\Domain\Calendar\GoogleCalendarClient::configured())
                <p><a class="button button-outline button-full" href="{{ route('google.connect') }}">Sign in with Office Google Account</a></p>
            @endif
        </div>
        <p class="login-footer">Metrotech internal access</p>
    </main>
</body>
</html>

