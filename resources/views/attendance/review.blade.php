@extends('layouts.app')

@section('content')
<div class="page-header"><h1>Attendance Records</h1></div>
<details class="hrm-inline-help attendance-review-help">
    <summary>@include('partials.icon', ['name' => 'info']) Evidence & privacy</summary>
    <p>Only authorized punch locations and selfie evidence are shown. There is no continuous location tracking.</p>
</details>
<div class="panel">
    <div class="table-scroll" tabindex="0" role="region" aria-label="Scrollable table">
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
                            <div class="attendance-evidence-stack" aria-label="Clock In and Clock Out evidence">
                                @forelse($session->punches->sortBy(fn ($proof) => $proof->punch_type === 'in' ? 0 : 1) as $punch)
                                    @php
                                        $point = [[
                                            'type' => strtoupper($punch->punch_type),
                                            'latitude' => (float) $punch->latitude,
                                            'longitude' => (float) $punch->longitude,
                                            'accuracy_m' => $punch->accuracy_m,
                                            'time' => $punch->recorded_at_utc->timezone($session->timezone)->format('d M H:i'),
                                        ]];
                                        $punchLabel = strtoupper($punch->punch_type);
                                    @endphp
                                    <div class="attendance-evidence-line">
                                        <span class="attendance-evidence-type {{ $punch->punch_type === 'in' ? 'in' : 'out' }}">{{ $punchLabel }}</span>
                                        @if($punch->evidence_private_path !== 'expired')
                                            <a href="{{ route('attendance.evidence', $punch) }}" class="attendance-evidence-action"
                                                target="_blank" rel="noopener noreferrer"
                                                aria-label="View {{ $punchLabel }} selfie evidence" title="{{ $punchLabel }} photo">
                                                @include('partials.icon', ['name' => 'camera']) <span>Photo</span>
                                            </a>
                                        @else
                                            <span class="attendance-evidence-expired" title="Evidence expired after retention period">Expired</span>
                                        @endif
                                        <button type="button" class="attendance-evidence-action"
                                            data-view-gps data-employee="{{ $session->employee?->full_name ?? 'Employee' }}"
                                            data-points='@json($point)' aria-label="View {{ $punchLabel }} GPS location" title="{{ $punchLabel }} GPS">
                                            @include('partials.icon', ['name' => 'map-pin']) <span>Map</span>
                                        </button>
                                        <span class="attendance-evidence-accuracy" title="GPS accuracy at {{ $punchLabel }}">±{{ $punch->accuracy_m }}m</span>
                                    </div>
                                @empty
                                    <span class="row-secondary">No evidence</span>
                                @endforelse
                            </div>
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

<dialog id="attendance-review-dialog" class="attendance-dialog" aria-labelledby="attendance-review-heading">
    <div class="attendance-dialog-head">
        <div><span class="attendance-eyebrow">RECORDED PUNCHES ONLY</span>
            <h2 id="attendance-review-heading">GPS Evidence</h2>
            <p id="attendance-review-person"></p></div>
        <button type="button" id="attendance-review-close" aria-label="Close">×</button>
    </div>
    <div class="attendance-review-content">
        <div id="attendance-review-map" class="attendance-map" aria-label="Map of authorized saved Clock In/Out positions"></div>
        <div id="attendance-review-points" class="attendance-review-points"></div>
        <p class="attendance-privacy-note">Showing the saved GPS position for the selected punch only. No continuous tracking.</p>
    </div>
</dialog>
<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@6.15.0/dist/maplibre-gl.css">
<script type="module">
const dialog = document.getElementById('attendance-review-dialog');
const mapNode = document.getElementById('attendance-review-map');
const lines = document.getElementById('attendance-review-points');
const title = document.getElementById('attendance-review-person');
let map = null;
async function openReview(button) {
    const points = JSON.parse(button.dataset.points || '[]').filter(p=>
        Number.isFinite(p.latitude) && Number.isFinite(p.longitude));
    title.textContent = button.dataset.employee;
    lines.replaceChildren();
    points.forEach(p => {
        const line = document.createElement('div');
        line.className='attendance-review-point-line';
        line.textContent = p.type+' · '+p.time+' · '+p.latitude.toFixed(6)+', '+
            p.longitude.toFixed(6)+' · ±'+p.accuracy_m+' m';
        lines.appendChild(line);
    });
    dialog.showModal();
    try {
        const lib = await import('https://unpkg.com/maplibre-gl@6.15.0/dist/maplibre-gl.mjs');
        if (!dialog.open || !points.length) return;
        map = new lib.Map({
            container:mapNode,style:'https://tiles.openfreemap.org/styles/positron',
            center:[points[0].longitude,points[0].latitude],zoom:15,attributionControl:true
        });
        points.forEach(p=>new lib.Marker({color:p.type==='IN'?'#156bc4':'#0e9c8d'})
            .setLngLat([p.longitude,p.latitude]).addTo(map));
        if (points.length > 1) {
            const bounds = new lib.LngLatBounds();
            points.forEach(p=>bounds.extend([p.longitude,p.latitude]));
            map.on('load',()=>map.fitBounds(bounds,{padding:55,maxZoom:16,duration:0}));
        }
    } catch (_) {
        mapNode.textContent='Map unavailable. Recorded coordinates are listed below.';
    }
}
function closeReview() {
    dialog.close();
    if (map) {map.remove();map=null;}
    mapNode.replaceChildren();
}
document.querySelectorAll('[data-view-gps]').forEach(button=>button.addEventListener('click',()=>openReview(button)));
document.getElementById('attendance-review-close').addEventListener('click',closeReview);
dialog.addEventListener('close',()=>{if(map){map.remove();map=null;}mapNode.replaceChildren();});
</script>
@endsection
