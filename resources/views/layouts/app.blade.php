<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0c2854">
    <meta name="color-scheme" content="light">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Metrotech HRM">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <title>{{ $title ?? 'Dashboard' }} | {{ config('app.name') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/metrotech-favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('assets/hrm.css') }}?v=14">
<link rel="stylesheet" href="{{ asset('assets/calendar.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('assets/compact.css') }}?v=8">
    <link rel="stylesheet" href="{{ asset('assets/edit-dialog.css') }}?v=4">
    <link rel="stylesheet" href="{{ asset('assets/metrotech-date.css') }}?v=1">
</head>
<body class="hrm-app {{ request()->boolean('modal') ? 'embedded-form-view' : '' }}">
    <a href="#main-content" class="skip-link">Skip to content</a>
    @php $role = auth()->user()->role; @endphp
    <div class="app-shell">
        @unless(request()->boolean('modal'))
        <aside class="sidebar" aria-label="Main navigation">
            <div class="sidebar-head">
                <a href="{{ route('dashboard') }}" class="brand" aria-label="Metrotech HRM Dashboard">
                    <img src="{{ asset('assets/metrotech-logo.png') }}" alt="Metrotech" class="brand-logo">
                </a>
                <span class="brand-caption">People & Operations</span>
            </div>
            <nav class="sidebar-nav">
                @include('partials.navigation', ['role' => $role])
            </nav>
            <div class="sidebar-bottom">
                <span class="sidebar-indicator" aria-hidden="true"></span>
                <span>Metrotech Internal</span>
            </div>
        </aside>
        @endunless

        <div class="workspace">
            @unless(request()->boolean('modal'))
            <header class="topbar">
                <div class="topbar-inner">
                    <div class="topbar-heading">
                        <div class="topbar-eyebrow">METROTECH / HUMAN RESOURCES</div>
                        <strong class="topbar-product">HRM</strong>
                    </div>
                    <div class="topbar-right">
                        @if(in_array($role, [\App\Support\Roles::HR_ADMIN, \App\Support\Roles::EXECUTIVE], true))
                            <form action="{{ route('employees.index') }}" method="GET" class="top-search" role="search">
                                @include('partials.icon', ['name' => 'search'])
                                <label for="employee-search" class="visually-hidden">Search employees</label>
                                <input type="search" id="employee-search" name="q" placeholder="Search employees..." value="{{ request()->routeIs('employees.index') && is_string(request()->query('q')) ? request()->query('q') : '' }}" maxlength="120">
                            </form>
                        @endif
                        <div class="topbar-account" title="{{ auth()->user()->email }}">
                            <span class="account-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name ?: 'U', 0, 1)) }}</span>
                            <div class="account">
                                <span class="account-name">{{ auth()->user()->name }}</span>
                                <span class="account-role">{{ \App\Support\Roles::label($role) }}</span>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('logout') }}" class="logout-form">
                            @csrf
                            <button type="submit" class="button button-ghost signout-button" title="Sign out" aria-label="Sign out">
                                @include('partials.icon', ['name' => 'log-out'])
                                <span>Sign out</span>
                            </button>
                        </form>
                    </div>
                </div>
                <details class="mobile-menu">
                    <summary>@include('partials.icon', ['name' => 'menu']) <span>Menu</span></summary>
                    <nav aria-label="Mobile navigation">
                        @include('partials.navigation', ['role' => $role])
                    </nav>
                </details>
            </header>
            @endunless
            <main id="main-content" class="main">
                @yield('content')
            </main>
        </div>
    </div>
    <script defer src="{{ asset('assets/metrotech-select.js') }}?v=3"></script>
    <script defer src="{{ asset('assets/metrotech-date.js') }}?v=2"></script>
    @unless(request()->boolean('modal'))
    <dialog id="metrotech-edit-dialog" class="metrotech-edit-dialog" aria-labelledby="metrotech-edit-title">
        <header class="metrotech-edit-dialog-head">
            <h2 id="metrotech-edit-title">Edit record</h2>
            <button type="button" class="metrotech-edit-dialog-close" aria-label="Close form" data-edit-dialog-close><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        </header>
        <div class="metrotech-edit-dialog-body">
            <p class="metrotech-edit-status" role="status" id="metrotech-edit-status">Loading form…</p>
            <iframe id="metrotech-edit-frame" title="Metrotech edit form" loading="eager"></iframe>
        </div>
    </dialog>
    @endunless
    <script defer src="{{ asset('assets/app.js') }}?v=1"></script>
    <script defer src="{{ asset('assets/edit-dialog.js') }}?v=3"></script>
</body>
</html>


