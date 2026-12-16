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
    <link rel="stylesheet" href="{{ asset('assets/compact.css') }}?v=9">
    <link rel="stylesheet" href="{{ asset('assets/edit-dialog.css') }}?v=4">
    <link rel="stylesheet" href="{{ asset('assets/metrotech-date.css') }}?v=1">
    <link rel="stylesheet" href="{{ asset('assets/ems.css') }}?v=4">
    @if(isset($birthdays))
        <link rel="stylesheet" href="{{ asset('assets/birthdays.css') }}?v=1">
    @endif
</head>
<body class="hrm-app {{ request()->boolean('modal') ? 'embedded-form-view' : '' }}">
    <a href="#main-content" class="skip-link">Skip to content</a>
    @php $role = auth()->user()->role; @endphp
    @unless(request()->boolean('modal'))
    <header class="product-bar">
        <details class="mobile-menu">
            <summary aria-label="Menu"><span class="visually-hidden">Menu</span>@include('partials.icon', ['name' => 'menu'])</summary>
            <nav aria-label="Mobile navigation">
                @include('partials.navigation', ['role' => $role])
            </nav>
        </details>
        <a href="{{ route('dashboard') }}" class="product-brand" aria-label="Metrotech HRM Dashboard">
            <img src="{{ asset('assets/metrotech-logo.png') }}" alt="Metrotech">
            <span>Human Resource Management System</span>
            <strong class="topbar-product">HRM</strong>
        </a>
        @if(in_array($role, [\App\Support\Roles::HR_ADMIN, \App\Support\Roles::EXECUTIVE], true))
            <details class="staff-search">
                <summary aria-label="Search employees" title="Search employees">@include('partials.icon', ['name'=>'search'])</summary>
                <form action="{{ route('employees.index') }}" method="GET" class="header-dropdown" role="search">
                    <label for="employee-search" class="visually-hidden">Search employees</label>
                    <input type="search" id="employee-search" name="q" placeholder="Search employees..." value="{{ request()->routeIs('employees.index') && is_string(request()->query('q')) ? request()->query('q') : '' }}" maxlength="120">
                    <button type="submit" class="button button-primary" aria-label="Search">@include('partials.icon', ['name'=>'search'])</button>
                </form>
            </details>
        @endif
        <details class="profile-menu">
            <summary aria-label="Account for {{ auth()->user()->name }}">
                <span class="profile-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name ?: 'U', 0, 1)) }}</span>
                <span class="profile-label">{{ auth()->user()->name }}<small>{{ \App\Support\Roles::label($role) }}</small></span>
                @include('partials.icon', ['name'=>'chevron-down'])
            </summary>
            <div class="header-dropdown">
                <strong>{{ auth()->user()->name }}</strong>
                <small>{{ auth()->user()->email }}</small>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="button button-ghost">
                        @include('partials.icon', ['name' => 'log-out']) Sign out
                    </button>
                </form>
            </div>
        </details>
    </header>
    @endunless
    <div class="app-shell">
        @unless(request()->boolean('modal'))
        <aside class="sidebar" aria-label="Main navigation">
            <nav class="sidebar-nav">
                @include('partials.navigation', ['role' => $role])
            </nav>
        </aside>
        @endunless
        <div class="workspace">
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
    <script defer src="{{ asset('assets/app.js') }}?v=3"></script>
    <script defer src="{{ asset('assets/edit-dialog.js') }}?v=3"></script>
</body>
</html>


