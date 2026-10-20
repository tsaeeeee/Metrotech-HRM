@extends('layouts.app')

@section('content')
<div class="page-header"><h1>Attendance Records</h1></div>
<p class="access-intro">Authorized review of recorded punches. Locations represent Clock In/Out events only; there is no continuous employee tracking.</p>
<div class="panel">
    <div class="table-scroll">
        <table class="module-table management-table">
            <thead><tr><th>Work Date</th><th>Employee</th><th>Shift / Team</th><th>Clock In</th><th>Clock Out</th><th>Status</th><th>Evidence</th></tr></thead>
            <tbody>
                @forelse($sessions as $session)
                    <tr>
                        <td>{{ $session->work_date->format('d M Y') }}</td>
                        <td><strong>{{ $session->employee?->full_name ?? '—' }}</strong><div class="row-secondary">{{ $session->employee?->employee_number }}</div></td>
                        <td>{{ $session->assignment?->shiftTemplate?->code ?? '—' }}<div class="row-secondary">{{ strtoupper($session->policy_type) }}</div></td>
                        <td>{{ $session->clock_in_at_utc->timezone($session->timezone)->format('H:i') }}</td>
                        <td>{{ $session->clock_out_at_utc?->timezone($session->timezone)->format('H:i') ?? 'Pending' }}</td>
                        <td><span class="status {{ $session->status === 'valid' ? 'status-ok' : '' }}">{{ str_replace('_',' ',ucfirst($session->status)) }}</span>
                            <div class="row-secondary">{{ $session->elapsed_minutes === null ? '—' : $session->elapsed_minutes.' min' }}</div></td>
                        <td>
                            @foreach($session->punches as $punch)
                                <div class="attendance-proof-row"><strong>{{ strtoupper($punch->punch_type) }}</strong>
                                    @if($punch->evidence_private_path !== 'expired')
                                        <a href="{{ route('attendance.evidence', $punch) }}" target="_blank" rel="noopener noreferrer">View photo</a>
                                    @else
                                        <span>Expired</span>
                                    @endif
                                    <span title="Recorded GPS position">±{{ $punch->accuracy_m }}m</span>
                                </div>
                            @endforeach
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
@endsection
