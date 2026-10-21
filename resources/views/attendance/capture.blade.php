<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#071c38">
    <meta name="color-scheme" content="dark">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Metrotech HRM">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · Metrotech HRM</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/metrotech-favicon.svg') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="stylesheet" href="{{ asset('assets/attendance-capture.css') }}?v=1">
    <link rel="stylesheet" href="https://unpkg.com/maplibre-gl@6.15.0/dist/maplibre-gl.css">
</head>
<body class="capture-body">
<main class="capture-screen"
    id="capture-screen"
    data-punch-url="{{ route('attendance.punch') }}"
    data-return-url="{{ route('attendance.index') }}"
    data-shift-id="{{ $shift->id }}"
    data-type="{{ $punchType }}"
    data-policy="{{ $shift->policy_type }}"
    data-site-name="{{ $shift->worksite?->name ?? '' }}"
    data-site-lat="{{ $shift->worksite?->latitude ?? '' }}"
    data-site-lon="{{ $shift->worksite?->longitude ?? '' }}"
    data-site-radius="{{ $shift->worksite?->geofence_radius_m ?? '' }}"
    data-max-accuracy="{{ $shift->worksite?->max_accuracy_m ?? 100 }}"
    aria-label="Attendance {{ $title }} capture">

    <div class="capture-map" id="capture-map" aria-label="Live GPS map with the worksite geofence"></div>
    <div class="capture-map-fallback" id="capture-map-fallback" hidden>
        <span aria-hidden="true">⌖</span>
        <strong>Map temporarily unavailable</strong>
        <small>GPS validation is still available.</small>
    </div>
    <div class="capture-map-tint" aria-hidden="true"></div>

    <header class="capture-top">
        <a class="capture-icon-button capture-back" href="{{ route('attendance.index') }}" aria-label="Back to My Attendance" title="Back">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        </a>
        <div class="capture-title-group">
            <span class="capture-kicker"><span class="capture-live-dot"></span> METROTECH / FIELD ATTENDANCE</span>
            <h1>{{ $title }}</h1>
            <p title="{{ $shift->worksite?->name ?? 'Mobile Team' }}">
                {{ strtoupper($shift->policy_type) }} · {{ $shift->worksite?->name ?? 'Flexible location' }}
            </p>
        </div>
        <button class="capture-icon-button capture-menu-toggle" id="capture-menu-toggle" type="button"
            aria-label="Open navigation" aria-expanded="false" aria-controls="capture-nav">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
    </header>

    <div class="capture-status-strip" aria-live="polite">
        <span id="capture-gps-chip" class="capture-pill"><span class="capture-pill-dot"></span> GPS locating</span>
        <span id="capture-camera-chip" class="capture-pill"><span class="capture-pill-dot"></span> Camera loading</span>
    </div>

    <section class="capture-camera-tile" aria-label="Front camera live preview">
        <video id="capture-camera" autoplay playsinline muted aria-label="Front camera"></video>
        <div id="capture-camera-cover" class="capture-camera-cover">
            <svg viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" aria-hidden="true"><rect x="2" y="5" width="15" height="14" rx="3"/><path d="m17 10 5-3v10l-5-3"/></svg>
            <span>Starting camera</span>
        </div>
        <div class="capture-camera-label"><span class="capture-rec-dot"></span> FRONT CAM</div>
        <button id="capture-camera-retry" type="button" class="capture-camera-retry" hidden>Retry camera</button>
    </section>

    <div class="capture-map-legend" aria-hidden="true">
        <span><i class="capture-user-key"></i> You</span>
        @if($shift->policy_type === 'ms')
            <span><i class="capture-site-key"></i> Worksite</span>
        @endif
    </div>

    <section class="capture-bottom" aria-labelledby="capture-shift-title">
        <div class="capture-handle" aria-hidden="true"></div>
        <div class="capture-bottom-heading">
            <div>
                <span class="capture-section-tag">SHIFT ASSIGNMENT</span>
                <h2 id="capture-shift-title">{{ $shift->shiftTemplate?->code ?? 'Shift' }} <span>· {{ $shift->work_date->format('d M Y') }}</span></h2>
            </div>
            <span id="capture-radius-chip" class="capture-verdict pending">Checking location</span>
        </div>

        <div class="capture-readouts">
            <div class="capture-readout">
                <span>GPS ACCURACY</span>
                <strong id="capture-accuracy">Waiting…</strong>
            </div>
            <div class="capture-readout">
                <span>{{ $shift->policy_type === 'ms' ? 'WORKSITE DISTANCE' : 'LOCATION POLICY' }}</span>
                <strong id="capture-distance">{{ $shift->policy_type === 'ms' ? 'Locating…' : 'Flexible site' }}</strong>
            </div>
            <button id="capture-retry-gps" type="button" class="capture-refresh" aria-label="Refresh GPS location" title="Refresh GPS">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M20 7v5h-5"/><path d="M4 17v-5h5"/><path d="M5 9a8 8 0 0 1 14-2l1 5M4 12l1 5a8 8 0 0 0 14-2"/></svg>
            </button>
        </div>

        <div id="capture-error" class="capture-error" role="alert" hidden></div>
        <button type="button" id="capture-submit" class="capture-primary" disabled>
            <span class="capture-primary-symbol" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"><circle cx="12" cy="12" r="8"/><path d="m9 12 2 2 4-4"/></svg>
            </span>
            <span id="capture-submit-label">Preparing {{ $title }}…</span>
            <span aria-hidden="true" class="capture-primary-arrow">@include('partials.icon', ['name' => 'arrow-right'])</span>
        </button>

        <div class="capture-footnote">
            <span><span class="capture-security-icon">◆</span> Selfie + final GPS captured together when you tap</span>
            <span class="capture-time" id="capture-time">WIB</span>
        </div>
    </section>

    <div id="capture-nav-backdrop" class="capture-nav-backdrop" hidden></div>
    <nav class="capture-nav" id="capture-nav" aria-label="Attendance navigation" inert>
        <div class="capture-nav-head"><strong>Metrotech HRM</strong>
            <button id="capture-menu-close" type="button" class="capture-nav-close" aria-label="Close navigation">×</button>
        </div>
        <span class="capture-nav-label">MY WORKSPACE</span>
        <a href="{{ route('dashboard') }}">Dashboard <span>↗</span></a>
        <a href="{{ route('attendance.index') }}">My Attendance <span>↗</span></a>
        <a href="{{ route('my.schedule') }}">My Schedule <span>↗</span></a>
        <a href="{{ route('my.profile') }}">My Profile <span>↗</span></a>
        @if(auth()->user()->hasRole('team_lead'))
            <a href="{{ route('team.schedule') }}">Team Schedule <span>↗</span></a>
        @endif
        <div class="capture-nav-spacer"></div>
        <form action="{{ route('logout') }}" method="POST">@csrf
            <button type="submit">Sign out <span>↗</span></button>
        </form>
    </nav>
</main>
<script type="module" src="{{ asset('assets/attendance-capture.js') }}?v=1"></script>
</body>
</html>
