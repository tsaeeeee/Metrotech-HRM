@extends('layouts.app')

@section('content')
<div class="attendance-shell attendance-shell-compact">
    <header class="attendance-intro">
        <div>
            <h1>My Attendance</h1>
        </div>
        @if(config('company_policy.enabled'))<a class="button button-outline" href="{{ route('attendance.cases') }}">Report an attendance issue</a>@endif
        <a class="button button-outline" href="{{ route('my.schedule') }}">
            @include('partials.icon', ['name' => 'calendar']) <span>My Schedule</span>
        </a>
    </header>
    @if(session('success'))
        <div class="message success" role="status">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="message error" role="alert">
            <strong>Attendance not recorded.</strong>
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @if(!$employee)
        <div class="panel attendance-unlinked">Employee profile not linked. Contact HR.</div>
    @else
        <section class="attendance-identity" aria-label="Employee information">
            <span class="attendance-identity-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($employee->full_name, 0, 1)) }}</span>
            <div class="attendance-identity-person">
                <strong>{{ $employee->full_name }}</strong>
                <span>{{ $employee->employee_number }} <span aria-hidden="true">·</span> {{ now('Asia/Jakarta')->format('D, d M Y') }}</span>
            </div>
            <span class="attendance-identity-mode" title="Camera and GPS required">
                @include('partials.icon', ['name' => 'shield']) <span>Verified punch</span>
            </span>
        </section>

        @if(\App\Domain\Attendance\FacePilot::trialAccount($employee) && \App\Domain\Attendance\FacePilot::active($employee))
            <section class="panel form-panel" aria-label="Face check test">
                <strong>Face verification · Test only</strong>
                <p>No shift or GPS required. HRM logs the test time, device category and verification result. This does not record attendance.</p>
                <video hidden playsinline muted autoplay id="face-preview" style="max-width:100%;width:280px;transform:scaleX(-1)"></video>
                <button type="button" id="face-trial" class="button button-outline" data-token="{{ csrf_token() }}"
                    data-challenge="{{ route('face.challenge') }}" data-trial="{{ route('face.trial') }}">Test Clock In</button>
                <p id="face-help" role="status"></p>
                <link rel="stylesheet" href="{{ asset('assets/face-guide.css') }}?v=2">
                <script type="module" src="{{ asset('assets/face-pilot.js') }}?v=5"></script>
            </section>
        @endif
        <div class="attendance-workspace">
            <section class="panel attendance-shifts" aria-labelledby="att-shift-heading">
                <div class="panel-heading attendance-panel-heading">
                    <h2 id="att-shift-heading">@include('partials.icon', ['name' => 'calendar']) Scheduled shifts</h2>
                    <span class="attendance-panel-count">{{ $shifts->count() }} upcoming/recent</span>
                </div>
                @forelse($shifts as $shift)
                    @php
                        $session = $sessionByShift[$shift->id] ?? null;
                        $missed = !$session && $now->gt($shift->clockInDeadline());
                        $needsUpdate = !$session && !$missed && !$shift->matchesActiveTeam($memberTeam);
                        $canIn = !$session && !$missed && !$needsUpdate && $now->gte($shift->starts_at_utc->subHour());
                        $open = $session && $session->status === 'open';
                        $canOut = $open && !$shift->requiresCheckoutRequest($memberTeam, $now);
                        $eligible = $canIn || $canOut;
                        $starts = $shift->starts_at_utc->setTimezone($shift->timezone);
                        $ends = $shift->ends_at_utc->setTimezone($shift->timezone);
                    @endphp
                    <div class="attendance-shift-item">
                        <time class="attendance-shift-date" datetime="{{ $shift->work_date->format('Y-m-d') }}">{{ $shift->work_date->format('d M') }}</time>
                        <div class="attendance-shift-main">
                            <strong title="{{ $shift->shiftTemplate?->name ?? 'Shift' }}">{{ $shift->shiftTemplate?->code ?? 'Shift' }}</strong>
                            <span class="attendance-shift-time">{{ $starts->format('H:i') }}–{{ $ends->format('H:i') }} · {{ $shift->timezone === 'Asia/Jakarta' ? 'WIB' : ($shift->timezone === 'Asia/Makassar' ? 'WITA' : 'WIT') }}</span>
                            <small title="{{ $shift->team?->name }} · {{ $shift->worksite?->name ?? 'Flexible location' }}">{{ $shift->team?->name }} <span aria-hidden="true">·</span> {{ $shift->worksite?->name ?? 'Flexible location' }}</small>
                        </div>
                        <div class="attendance-shift-actions">
                            @if($session && $session->status !== 'open')
                                <span class="status {{ $session->status === 'valid' ? 'status-ok' : '' }}">{{ str_replace('_', ' ', ucfirst($session->status)) }}</span>
                            @elseif($open && !$canOut)
                                @include('attendance.checkout-request')
                            @elseif($missed && isset($pendingCheckins[$shift->id]))
                                <a class="button button-outline" href="{{ route('attendance.cases', ['case' => $pendingCheckins[$shift->id]]) }}">Request pending</a>
                            @elseif($missed)
                                <a class="button button-outline" href="{{ route('attendance.cases', ['checkin' => $shift->id]) }}">Request Clock In</a>
                            @elseif($needsUpdate && isset($pendingRoster[$shift->work_date->toDateString()]))
                                <span class="status">Schedule pending approval</span>
                            @elseif($needsUpdate)
                                <span class="status">Team changed · Ask HR to update shift</span>
                            @elseif($eligible)
                                <a class="button button-primary" href="{{ route('attendance.capture', ['shiftAssignment' => $shift->id, 'type' => $canOut ? 'out' : 'in']) }}">
                                    @include('partials.icon', ['name' => 'clock']) <span>{{ $canOut ? 'Clock Out' : 'Clock In' }}</span>
                                </a>
                            @else
                                <span class="status" title="{{ $session ? 'Attendance already recorded' : 'Shift is outside its attendance window' }}">{{ $session ? 'Recorded' : 'Not available yet' }}</span>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="panel-empty">No shifts near today. Check My Schedule or contact HR.</div>
                @endforelse
            </section>
            <section class="panel attendance-history" aria-labelledby="att-history-heading">
                <div class="panel-heading attendance-panel-heading">
                    <h2 id="att-history-heading">@include('partials.icon', ['name' => 'activity']) Recent attendance</h2><span class="attendance-panel-count">{{ $weeklyDays }} days · {{ $weeklyCount }} clock-ins this week</span>
                </div>
                @forelse($sessions as $session)
                    <div class="attendance-history-item">
                        <div>
                            <strong>{{ $session->attendanceDate()->format('d M Y') }}@if($session->attendanceDate()->toDateString() !== $session->work_date->toDateString()) <small>(Roster {{ $session->work_date->format('d M') }})</small>@endif · {{ $session->assignment?->shiftTemplate?->code ?? 'Shift' }}</strong>
                            @if($session->isManualEntry())<small>Approved manual entry · No device punches</small>@endif
                            @if($session->late_seconds > 0)<small>Late · {{ (int) ceil($session->late_seconds / 60) }} min</small>@endif
                            @if($session->effective_minutes !== null)<small>{{ $session->effective_minutes }} effective min · {{ $session->unpaid_break_minutes }} unpaid break min</small>@endif
                            <span>In {{ $session->clock_in_at_utc->timezone($session->timezone)->format('H:i') }}{{ $session->clock_out_at_utc ? ' · Out '.$session->clock_out_at_utc->timezone($session->timezone)->format('H:i') : ($session->status==='corrected' ? ' · Out '.($session->requests->where('kind','missing_out')->where('status','approved')->first()?->claimed_out?->timezone($session->timezone)->format('d M H:i') ?? 'corrected').' (approved correction)' : ' · Out pending') }}</span>
                        </div>
                        @if($session->status === \App\Models\AttendanceSession::OPEN
                            && $session->assignment?->status === \App\Models\ShiftAssignment::SCHEDULED)
                            @if($session->assignment->requiresCheckoutRequest($memberTeam, $now))
                                @include('attendance.checkout-request')
                            @else
                            <a class="button button-primary attendance-history-checkout"
                               href="{{ route('attendance.capture', ['shiftAssignment'=>$session->shift_assignment_id,'type'=>'out']) }}">Clock Out</a>
                            @endif
                        @else
                            <span class="status {{ $session->status === 'valid' ? 'status-ok' : '' }}">{{ str_replace('_',' ',ucfirst($session->status)) }}</span>
                        @endif
                    </div>
                @empty
                    <div class="panel-empty">No attendance yet.</div>
                @endforelse
            </section>
        </div>
        <details class="hrm-inline-help attendance-privacy-help">
            <summary>@include('partials.icon', ['name' => 'info']) Attendance & privacy</summary>
            <p>Camera and GPS are used during attendance. For enrolled pilot users, face checks replace photos and frames are discarded. The server validates your shift and location; there is no continuous tracking. Photo evidence is private and subject to the 30-day retention policy.</p>
        </details>
    @endif
</div>
@endsection

