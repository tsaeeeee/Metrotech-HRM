@extends('layouts.app')

@section('content')
<div class="attendance-shell">
    <section class="attendance-intro">
        <div><span class="attendance-eyebrow">EMPLOYEE SELF SERVICE</span>
            <h1>My Attendance</h1>
            <p>Clock In and Clock Out using a live selfie and your phone's current GPS location.</p></div>
        <a class="button button-outline" href="{{ route('my.schedule') }}">My Schedule →</a>
    </section>
    @if(session('success'))
        <div class="message success" role="status">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="message error" role="alert"><strong>Attendance was NOT submitted.</strong>
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @if(!$pilotAllowed)
        <div class="message warning" role="status">
            Attendance pilot is disabled for this account. HR must explicitly allowlist a dummy account before Clock In/Out testing.
            No selfie or GPS data is collected in this state.
        </div>
    @endif
    @if(!$employee)
        <div class="panel" style="padding:25px">Your user account is not linked to an Employee profile yet. Contact HR.</div>
    @else
        <section class="attendance-gradient">
            <div><span class="attendance-eyebrow">TODAY'S ATTENDANCE</span>
                <h2>{{ $employee->full_name }}</h2>
                <p>{{ $employee->employee_number }} · {{ now('Asia/Jakarta')->format('l, d F Y') }}</p>
            </div>
            <div class="attendance-gradient-chips"><span>Live GPS required</span><span>Camera selfie required</span></div>
        </section>
        <div class="attendance-workspace">
            <section class="panel attendance-shifts" aria-labelledby="att-shift-heading">
                <div class="panel-heading"><h2 id="att-shift-heading">My scheduled shifts</h2></div>
                @forelse($shifts as $shift)
                    @php
                        $session = $sessionByShift[$shift->id] ?? null;
                        $canIn = !$session && $now->greaterThanOrEqualTo($shift->starts_at_utc->subHour())
                            && $now->lessThanOrEqualTo($shift->ends_at_utc->addMinutes(120));
                        $canOut = $session && $session->status === 'open'
                            && $now->lessThanOrEqualTo($shift->ends_at_utc->addHours(4));
                        $eligible = $pilotAllowed && ($canIn || $canOut);
                    @endphp
                    <div class="attendance-shift-item">
                        <div class="attendance-shift-date">{{ $shift->work_date->format('d M') }}</div>
                        <div class="attendance-shift-main">
                            <strong>{{ $shift->shiftTemplate?->code ?? 'Shift' }} · {{ $shift->shiftTemplate?->name ?? 'Assigned Shift' }}</strong>
                            <span>{{ $shift->starts_at_utc->setTimezone($shift->timezone)->format('D H:i') }} – {{ $shift->ends_at_utc->setTimezone($shift->timezone)->format('D H:i') }} WIB</span>
                            <small>{{ $shift->team?->name }} · {{ $shift->worksite?->name ?? 'Mobile / flexible location' }}</small>
                        </div>
                        <div class="attendance-shift-actions">
                            @if($session && $session->status !== 'open')
                                <span class="status {{ $session->status === 'valid' ? 'status-ok' : '' }}">{{ str_replace('_',' ', ucfirst($session->status)) }}</span>
                            @elseif($eligible)
                                <a class="button button-primary" href="{{ route('attendance.capture', ['shiftAssignment' => $shift->id, 'type' => $canOut ? 'out' : 'in']) }}">
                                    {{ $canOut ? 'Clock Out' : 'Clock In' }}
                                </a>
                            @else
                                <span class="status">{{ $session ? 'Recorded' : 'Outside punch window' }}</span>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="panel-empty">No shifts near the current date. Ask HR to assign a shift in Schedule.</div>
                @endforelse
            </section>
            <section class="panel attendance-history" aria-labelledby="att-history-heading">
                <div class="panel-heading"><h2 id="att-history-heading">Recent attendance</h2></div>
                @forelse($sessions as $session)
                    <div class="attendance-history-item">
                        <div>
                            <strong>{{ $session->work_date->format('d M Y') }} · {{ $session->assignment?->shiftTemplate?->code ?? 'Shift' }}</strong>
                            <span>In {{ $session->clock_in_at_utc->timezone($session->timezone)->format('H:i') }}{{ $session->clock_out_at_utc ? ' · Out '.$session->clock_out_at_utc->timezone($session->timezone)->format('H:i') : ' · Clock Out pending' }}</span>
                        </div>
                        <span class="status {{ $session->status === 'valid' ? 'status-ok' : '' }}">{{ str_replace('_',' ',ucfirst($session->status)) }}</span>
                    </div>
                @empty
                    <div class="panel-empty">No attendance recorded yet.</div>
                @endforelse
            </section>
        </div>
    @endif
</div>

@endsection
