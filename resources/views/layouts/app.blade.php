<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b3768">
    <meta name="color-scheme" content="light">
    <title>{{ $title ?? 'Dashboard' }} · {{ config('app.name') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/metrotech-favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('assets/hrm.css') }}">
</head>
<body class="hrm-app">
    <a href="#main-content" class="skip-link">Skip to content</a>

    <header class="topbar">
        <div class="topbar-inner">
            <a href="{{ route('dashboard') }}" class="brand" aria-label="Metrotech HRM Dashboard">
                <img src="{{ asset('assets/metrotech-logo.png') }}" alt="Metrotech" class="brand-logo">
                <span class="brand-divider" aria-hidden="true"></span>
                <span class="brand-product">HRM</span>
            </a>

            <div class="topbar-right">
                <div class="account" title="{{ auth()->user()->email }}">
                    <span class="account-name">{{ auth()->user()->name }}</span>
                    <span class="account-role">{{ \App\Support\Roles::label(auth()->user()->role) }}</span>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="button button-outline">Sign out</button>
                </form>
            </div>
        </div>
    </header>

    <div class="app-body">
        <aside class="sidebar" aria-label="Main navigation">
            <nav class="sidebar-nav">
                <a href="{{ route('dashboard') }}" class="nav-link current" aria-current="page">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <rect x="3" y="3" width="7" height="7" rx="1"></rect>
                        <rect x="14" y="3" width="7" height="7" rx="1"></rect>
                        <rect x="3" y="14" width="7" height="7" rx="1"></rect>
                        <rect x="14" y="14" width="7" height="7" rx="1"></rect>
                    </svg>
                    Dashboard
                </a>
            </nav>
            <div class="sidebar-bottom">
                <span class="environment">Development · v1</span>
            </div>
        </aside>

        <main id="main-content" class="main">
            @yield('content')
        </main>
    </div>
</body>
</html>
