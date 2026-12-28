@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('assets/attendance-report.css') }}?v=1">
<header class="page-header records-header">
    <h1>Attendance Records</h1>
    <a class="button button-outline" href="{{ route('attendance.review',request()->only('week','employee_id') + ['export'=>'csv']) }}">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
        Export CSV
    </a>
</header>
<form id="records-filter" class="panel records-filter" action="{{ route('attendance.review') }}" method="get">
    <div class="field"><label for="records-week">Week containing</label>
        <input type="date" id="records-week" name="week" value="{{ request('week') }}">
    </div>
    <div class="field"><label for="records-person">Employee</label>
        <select id="records-person" name="employee_id"><option value="">All employees</option>
            @foreach($people as $person)<option value="{{ $person->id }}" @selected(request('employee_id') == $person->id)>{{ $person->full_name }}</option>@endforeach
        </select>
    </div>
    <div class="records-actions">
        <button class="button button-primary" type="submit">Filter</button>
        <a class="button button-outline" href="{{ route('attendance.review') }}">Reset</a>
    </div>
    <div class="records-count">@if(isset($presentDays)){{ $presentDays }} days · @endif{{ $sessions->total() }} clock-ins</div>
</form>
@if($weekSummary)
<div class="table-scroll panel">
    <table class="module-table" aria-label="Clock-ins and scheduled shifts">
        <thead><tr><th>Week</th>@foreach($weekSummary as $d)<th>{{ $d[0] }}</th>@endforeach</tr></thead>
        <tbody>
            <tr><th>Clock-ins</th>@foreach($weekSummary as $d)<td>{{ $d[1] }}</td>@endforeach</tr>
            <tr><th>Scheduled shift</th>@foreach($weekSummary as $d)<td>{{ $d[2] }}</td>@endforeach</tr>
        </tbody>
    </table>
</div>
@endif
<details class="hrm-inline-help attendance-review-help">
    <summary>@include('partials.icon', ['name' => 'info']) Evidence & privacy</summary>
    <p>Only authorized punch locations and verification evidence are shown. There is no continuous location tracking.</p>
</details>
<div class="panel">
    <div class="table-scroll" tabindex="0" role="region" aria-label="Scrollable table">
        <table class="module-table management-table">
            <thead><tr><th>Clock-in date</th><th>Employee</th><th>Shift / Team</th><th>Clock In</th><th>Clock Out</th><th>Status</th><th>Evidence</th></tr></thead>
            <tbody>
                @forelse($sessions as $session)
                    <tr>
                        <td>{{ $session->attendanceDate()->format('d M Y') }}@if($session->attendanceDate()->toDateString() !== $session->work_date->toDateString()) <small>(Roster {{ $session->work_date->format('d M') }})</small>@endif</td>
                        <td><strong>{{ $session->employee?->full_name ?? '—' }}</strong><div class="row-secondary">{{ $session->employee?->employee_number }}</div></td>
                        <td>{{ $session->assignment?->shiftTemplate?->code ?? '—' }}<div class="row-secondary">{{ strtoupper($session->policy_type) }}</div></td>
                        <td>{{ $session->clock_in_at_utc->timezone($session->timezone)->format('H:i') }}</td>
                        <td>{{ $session->clock_out_at_utc?->timezone($session->timezone)->format('H:i') ?? ($session->requests->where('kind','missing_out')->where('status','approved')->first()?->claimed_out?->timezone($session->timezone)->format('d M H:i') ? $session->requests->where('kind','missing_out')->where('status','approved')->first()->claimed_out->timezone($session->timezone)->format('d M H:i').' (approved correction)' : 'Pending') }}</td>
                        <td><span class="status {{ $session->status === 'valid' ? 'status-ok' : '' }}">{{ str_replace('_',' ',ucfirst($session->status)) }}</span>
                            <div class="row-secondary">{{ $session->isManualEntry() ? 'Approved manual entry' : 'Recorded' }}: {{ $session->elapsed_minutes === null ? '—' : $session->elapsed_minutes.' min' }}</div>
                            @if($session->effective_minutes !== null)<div class="row-secondary">Effective: {{ $session->effective_minutes }} min</div>@endif
                            @foreach($session->requests->where('status','approved') as $approved)<a class="row-secondary" href="{{ route('attendance.cases',['case'=>$approved->id]) }}">{{ \App\Models\AttendanceCase::KINDS[$approved->kind] }} · approved</a>@endforeach</td>
                        <td>
                            @php
                                $evidence = $session->punches->sortBy(fn ($proof) => $proof->punch_type === 'in' ? 0 : 1)
                                    ->map(fn ($punch) => [
                                        'type' => strtoupper($punch->punch_type),
                                        'latitude' => (float) $punch->latitude,
                                        'longitude' => (float) $punch->longitude,
                                        'accuracy_m' => $punch->accuracy_m,
                                        'time' => $punch->recorded_at_utc->timezone($session->timezone)->format('d M Y H:i'),
                                        'verified' => $punch->evidence_type === 'face_verification',
                                        'photo' => !$punch->evidence_private_path || $punch->evidence_private_path === 'expired' ? null : route('attendance.evidence', $punch),
                                    ])->values()->all();
                            @endphp
                            @if($evidence)
                                <button type="button" class="attendance-evidence-action" data-view-evidence
                                    data-employee="{{ $session->employee?->full_name ?? 'Employee' }}"
                                    data-points='@json($evidence)' aria-haspopup="dialog">
                                    @include('partials.icon', ['name' => 'camera']) Evidence
                                </button>
                            @else
                                <span class="row-secondary">{{ $session->isManualEntry() ? 'No device punches' : 'No evidence' }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="table-empty">No attendance records yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@if($sessions->hasPages())
<nav class="pagination" aria-label="Attendance pages">
    <span>Page {{ $sessions->currentPage() }} of {{ $sessions->lastPage() }}</span>
    <div class="pagination-actions">
        @if($sessions->previousPageUrl()) <a class="button button-outline" href="{{ $sessions->previousPageUrl() }}">Previous</a> @endif
        @if($sessions->nextPageUrl()) <a class="button button-outline" href="{{ $sessions->nextPageUrl() }}">Next</a> @endif
    </div>
</nav>
@endif

<dialog id="attendance-review-dialog" class="attendance-dialog evidence-dialog" aria-labelledby="attendance-review-heading">
    <div class="attendance-dialog-head">
        <div><h2 id="attendance-review-heading">Attendance Evidence</h2><p id="attendance-review-person"></p></div>
        <button type="button" id="attendance-review-close" aria-label="Close evidence">@include('partials.icon', ['name' => 'close'])</button>
    </div>
    <div class="attendance-review-content">
        <div class="evidence-punch-switch" aria-label="Select punch">
            <button type="button" class="button button-outline" data-evidence-type="IN" aria-pressed="false">Clock In</button>
            <button type="button" class="button button-outline" data-evidence-type="OUT" aria-pressed="false">Clock Out</button>
        </div>
        <p id="evidence-time" class="evidence-meta"></p>
        <div class="evidence-media-grid">
            <figure class="evidence-photo-wrap">
                <img id="evidence-photo" alt="" hidden referrerpolicy="no-referrer">
                <p id="evidence-photo-status" role="status"></p>
            </figure>
            <div>
                <div id="attendance-review-map" class="attendance-map" aria-label="Saved punch location"></div>
                <p id="evidence-map-status" class="evidence-meta" role="status"></p>
            </div>
        </div>
        <p id="attendance-review-points" class="evidence-meta"></p>
    </div>
</dialog>
<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@6.15.0/dist/maplibre-gl.css">
<script type="module" src="{{ asset('assets/attendance-evidence.js') }}?v=4"></script>
@endsection
