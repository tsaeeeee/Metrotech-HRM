<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>Switch account · Metrotech HRM</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('assets/metrotech-favicon.svg') }}">
<link rel="stylesheet" href="{{ asset('assets/hrm.css') }}?v=3">
    <link rel="stylesheet" href="{{ asset('assets/ems.css') }}?v=1">
</head>
<body class="login-body">
<main class="login-main">
<div class="login-brand"><img class="login-logo" src="{{ asset('assets/metrotech-logo.png') }}" alt="Metrotech"><span>HRM</span></div>
<section class="login-panel">
<h1>Another account is signed in</h1>
<p class="access-muted">This activation link is still valid, but your current HRM session belongs to another account. For employee onboarding, open the link in a private/incognito window, or sign out here to continue. Your invitation is not consumed by opening this page.</p>
<form method="POST" action="{{ route('access.activate.switch', ['token' => $token]) }}" class="form-stack">
@csrf
<button type="submit" class="button button-primary button-full">Sign out and set employee password</button>
</form>
<p class="access-muted" style="margin-top:18px"><a href="{{ route('dashboard') }}">Keep my current session</a></p>
</section>
<p class="login-footer">Metrotech Internal · Account activation</p>
</main>
</body>
</html>
