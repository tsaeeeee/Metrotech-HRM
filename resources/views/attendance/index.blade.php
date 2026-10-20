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
                                <button class="button button-primary" type="button" data-start-attendance
                                    data-shift="{{ $shift->id }}"
                                    data-type="{{ $canOut ? 'out' : 'in' }}"
                                    data-policy="{{ $shift->policy_type }}"
                                    data-worksite="{{ $shift->worksite?->name ?? '' }}"
                                    data-latitude="{{ $shift->worksite?->latitude ?? '' }}"
                                    data-longitude="{{ $shift->worksite?->longitude ?? '' }}"
                                    data-radius="{{ $shift->worksite?->geofence_radius_m ?? '' }}"
                                    data-accuracy="{{ $shift->worksite?->max_accuracy_m ?? 100 }}">
                                    {{ $canOut ? 'Clock Out' : 'Clock In' }}
                                </button>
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

@if($employee && $pilotAllowed)
<dialog id="attendance-dialog" class="attendance-dialog" aria-labelledby="attendance-dialog-heading">
    <div class="attendance-dialog-head">
        <div><span class="attendance-eyebrow">VERIFIED LOCATION & SELFIE</span>
            <h2 id="attendance-dialog-heading">Clock In</h2>
            <p id="attendance-shift-caption"></p></div>
        <button type="button" id="attendance-close" aria-label="Close">×</button>
    </div>
    <form id="attendance-form" action="{{ route('attendance.punch') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="shift_assignment_id" id="attendance-shift">
        <input type="hidden" name="type" id="attendance-type">
        <input type="hidden" name="latitude" id="attendance-latitude">
        <input type="hidden" name="longitude" id="attendance-longitude">
        <input type="hidden" name="accuracy_m" id="attendance-accuracy">
        <input type="hidden" name="position_time_ms" id="attendance-position-time">
        <input type="file" name="selfie" accept="image/jpeg" id="attendance-file" hidden required>

        <div class="attendance-camera" id="attendance-camera">
            <video id="attendance-video" autoplay muted playsinline aria-label="Selfie camera preview"></video>
            <img id="attendance-photo" alt="Selfie captured for this punch" hidden>
            <div class="attendance-camera-hint" id="attendance-camera-message">Allow camera access to capture a selfie.</div>
        </div>
        <button class="button button-outline" type="button" id="attendance-capture" disabled>Capture live selfie</button>

        <div class="attendance-gps-line">
            <span><strong>Live GPS</strong><small id="attendance-gps-status">Waiting for device location…</small></span>
            <button type="button" class="button button-outline" id="attendance-retry-gps">Refresh GPS</button>
        </div>
        <div id="attendance-map" class="attendance-map" role="img" aria-label="Current location and assigned worksite"></div>
        <p class="attendance-map-note" id="attendance-location-note">Location details will appear here. Map availability is not used for server-side validation.</p>
        <p class="attendance-privacy-note">Your location is accessed only while this check-in screen is open. Only this punch location and selfie are stored. Browser GPS and camera input cannot guarantee liveness or prevent spoofing.</p>
        <div class="attendance-form-actions">
            <button type="button" class="button button-outline" id="attendance-cancel">Cancel</button>
            <button class="button button-primary" type="submit" id="attendance-submit" disabled>Submit Clock In</button>
        </div>
        <p id="attendance-form-status" class="attendance-submit-status" role="status"></p>
    </form>
</dialog>
<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@6.15.0/dist/maplibre-gl.css">
<script type="module">
// Load the optional map library only when user opens attendance. A tile/CDN
// outage must NEVER prevent camera, GPS capture or a server-validated punch.
let maplibregl = null;
const dialog = document.getElementById('attendance-dialog');
const form = document.getElementById('attendance-form');
const video = document.getElementById('attendance-video');
const photo = document.getElementById('attendance-photo');
const capture = document.getElementById('attendance-capture');
const submit = document.getElementById('attendance-submit');
const gpsText = document.getElementById('attendance-gps-status');
const gpsNote = document.getElementById('attendance-location-note');
const formStatus = document.getElementById('attendance-form-status');
const fileInput = document.getElementById('attendance-file');
const mapContainer = document.getElementById('attendance-map');
let stream = null;
let watchId = null;
let map = null;
let marker = null;
let siteMarker = null;
let position = null;
let currentShift = null;
let currentType = null;
let captured = false;
let mapReady = false;

function setField(id, value) { document.getElementById(id).value = String(value); }
function distanceMeters(lat1, lon1, lat2, lon2) {
    const toRad = Math.PI / 180, dlat = (lat2-lat1)*toRad, dlon=(lon2-lon1)*toRad;
    const a = Math.sin(dlat/2)**2 + Math.cos(lat1*toRad)*Math.cos(lat2*toRad)*Math.sin(dlon/2)**2;
    return Math.round(6371000*2*Math.atan2(Math.sqrt(a),Math.sqrt(1-a)));
}
function circlePolygon(lat, lon, radius) {
    const points = [];
    for (let i=0; i<=64; i++) {
        const angle = i * 2 * Math.PI / 64;
        points.push([lon + Math.sin(angle)*radius/(111320*Math.max(.1,Math.cos(lat*Math.PI/180))),
                     lat + Math.cos(angle)*radius/111320]);
    }
    return {type:'Feature',geometry:{type:'Polygon',coordinates:[points]},properties:{}};
}
function updateReady() {
    const fresh = position && Date.now()-position.timestamp < 75000;
    const adequate = position && currentShift &&
        position.coords.accuracy <= Number(currentShift.dataset.accuracy || 100);
    const hasSite = currentShift && currentShift.dataset.policy === 'ms';
    const inside = !hasSite || (position &&
        distanceMeters(position.coords.latitude,position.coords.longitude,
            Number(currentShift.dataset.latitude),Number(currentShift.dataset.longitude))
        <= Number(currentShift.dataset.radius));
    submit.disabled = !captured || !fresh || !adequate || !inside;
    if (!fresh && captured) gpsText.textContent = 'GPS is stale. Tap Refresh GPS.';
}
function paintMap() {
    if (!position || !mapReady || !map) return;
    const lat = position.coords.latitude, lon = position.coords.longitude;
    const point = [lon,lat];
    if (!marker) marker = new maplibregl.Marker({color:'#175fb8'}).setLngLat(point).addTo(map);
    else marker.setLngLat(point);
    map.flyTo({center:point,zoom:16,essential:false,duration:400});
    const acc = Math.max(1, position.coords.accuracy);
    const accuracySource = map.getSource('gps-accuracy');
    if (accuracySource) accuracySource.setData(circlePolygon(lat,lon,acc));
    const siteLat = Number(currentShift?.dataset.latitude), siteLon = Number(currentShift?.dataset.longitude);
    const hasSite = currentShift?.dataset.policy === 'ms' && Number.isFinite(siteLat) && Number.isFinite(siteLon);
    if (hasSite) {
        if (!siteMarker) siteMarker = new maplibregl.Marker({color:'#0d9995'}).setLngLat([siteLon,siteLat]).addTo(map);
        else siteMarker.setLngLat([siteLon,siteLat]);
        const source = map.getSource('worksite-zone');
        if (source) source.setData(circlePolygon(siteLat,siteLon,Number(currentShift.dataset.radius)));
    }
}
async function createMap() {
    if (map) return;
    try {
        if (!maplibregl) maplibregl = await import('https://unpkg.com/maplibre-gl@6.15.0/dist/maplibre-gl.mjs');
        if (!dialog.open) return;
        map = new maplibregl.Map({
            container:mapContainer,
            style:'https://tiles.openfreemap.org/styles/positron',
            center:[106.8,-6.2], zoom:11,
            attributionControl:true,
        });
        map.addControl(new maplibregl.NavigationControl({showCompass:false}),'top-right');
        map.on('load', () => {
            mapReady = true;
            map.addSource('gps-accuracy',{type:'geojson',data:circlePolygon(-6.2,106.8,1)});
            map.addLayer({id:'gps-accuracy-fill',type:'fill',source:'gps-accuracy',
                paint:{'fill-color':'#2076d8','fill-opacity':.17}});
            map.addSource('worksite-zone',{type:'geojson',data:circlePolygon(-6.2,106.8,1)});
            map.addLayer({id:'worksite-zone-fill',type:'fill',source:'worksite-zone',
                paint:{'fill-color':'#0b9b93','fill-opacity':.12}});
            map.addLayer({id:'worksite-zone-line',type:'line',source:'worksite-zone',
                paint:{'line-color':'#0b9b93','line-width':2,'line-dasharray':[3,2]}});
            paintMap();
        });
        map.on('error', () => {
            mapContainer.setAttribute('aria-label','Map tiles unavailable. GPS details below are still available.');
        });
    } catch (_) {
        mapContainer.textContent = 'Map temporarily unavailable — GPS validation still works.';
        gpsNote.textContent = 'Map unavailable. Device coordinates and accuracy remain visible.';
    }
}
function onGPS(gps) {
    if (!dialog.open) return;
    position = gps;
    const c = gps.coords;
    setField('attendance-latitude',c.latitude.toFixed(7));
    setField('attendance-longitude',c.longitude.toFixed(7));
    setField('attendance-accuracy',c.accuracy.toFixed(2));
    setField('attendance-position-time',gps.timestamp);
    const acceptableAccuracy = Number(currentShift?.dataset.accuracy || 100);
    const siteLat = Number(currentShift?.dataset.latitude), siteLon = Number(currentShift?.dataset.longitude);
    const isMs = currentShift?.dataset.policy === 'ms';
    const dist = isMs ? distanceMeters(c.latitude,c.longitude,siteLat,siteLon) : null;
    gpsText.textContent = '±'+Math.round(c.accuracy)+' m · '+(c.accuracy <= acceptableAccuracy ? 'Accuracy OK':'Poor accuracy');
    gpsNote.textContent = c.latitude.toFixed(6)+', '+c.longitude.toFixed(6)
        + (isMs ? ' · '+dist+' m from '+currentShift.dataset.worksite+
            ' (radius '+currentShift.dataset.radius+' m)' : ' · Mobile: flexible worksite')
        + '. Final decision is made on the server.';
    updateReady();
    paintMap();
}
function startGPS() {
    if (!navigator.geolocation) {
        gpsText.textContent = 'GPS is not supported by this browser.';
        return;
    }
    if (watchId !== null) navigator.geolocation.clearWatch(watchId);
    gpsText.textContent = 'Requesting high-accuracy GPS…';
    watchId = navigator.geolocation.watchPosition(onGPS,
        err => { gpsText.textContent = 'GPS unavailable: '+err.message; submit.disabled = true; },
        {enableHighAccuracy:true,maximumAge:0,timeout:18000});
}
async function startCamera() {
    if (!navigator.mediaDevices?.getUserMedia) {
        formStatus.textContent = 'Camera not available. Open this site in HTTPS on your phone.';
        return;
    }
    try {
        stream = await navigator.mediaDevices.getUserMedia({
            video:{facingMode:'user',width:{ideal:960},height:{ideal:960}},audio:false
        });
        if (!dialog.open) { stream.getTracks().forEach(t=>t.stop()); return; }
        video.srcObject = stream;
        await video.play();
        capture.disabled = false;
        formStatus.textContent = 'Camera is ready. Take a selfie before submitting.';
    } catch (err) {
        formStatus.textContent = 'Camera permission is required. '+err.message;
    }
}
function shutdown() {
    if (watchId !== null) navigator.geolocation.clearWatch(watchId);
    watchId = null;
    if (stream) stream.getTracks().forEach(t=>t.stop());
    stream = null;
    video.srcObject = null;
    if (photo.src.startsWith('blob:')) URL.revokeObjectURL(photo.src);
    photo.hidden = true; video.hidden = false;
    photo.removeAttribute('src');
    position = null; captured = false; capture.disabled = true;
    submit.disabled = true; fileInput.value = '';
    if (map) { map.remove(); map = null; marker = null; siteMarker = null; mapReady = false; }
    mapContainer.replaceChildren();
}
function closeDialog() {
    if (dialog.open) dialog.close();
    shutdown();
}
document.querySelectorAll('[data-start-attendance]').forEach(button => {
    button.addEventListener('click', () => {
        currentShift = button;
        currentType = button.dataset.type;
        setField('attendance-shift',button.dataset.shift);
        setField('attendance-type',currentType);
        document.getElementById('attendance-dialog-heading').textContent =
            currentType === 'in' ? 'Clock In' : 'Clock Out';
        document.getElementById('attendance-shift-caption').textContent =
            (button.dataset.policy==='ms' ? 'MS · '+button.dataset.worksite : 'Mobile · Flexible location');
        submit.textContent = currentType === 'in' ? 'Submit Clock In' : 'Submit Clock Out';
        formStatus.textContent = '';
        dialog.showModal();
        startCamera();
        startGPS();
        createMap();
    });
});
capture.addEventListener('click',async () => {
    if (!stream || !video.videoWidth || !video.videoHeight) return;
    if (captured) {
        if (photo.src.startsWith('blob:')) URL.revokeObjectURL(photo.src);
        photo.removeAttribute('src'); photo.hidden = true; video.hidden = false;
        fileInput.value = ''; captured = false;
        capture.textContent = 'Capture live selfie'; updateReady();
        return;
    }
    const canvas = document.createElement('canvas');
    const scale = Math.min(1,960/Math.max(video.videoWidth,video.videoHeight));
    canvas.width = Math.round(video.videoWidth*scale);
    canvas.height = Math.round(video.videoHeight*scale);
    canvas.getContext('2d').drawImage(video,0,0,canvas.width,canvas.height);
    const blob = await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',.78));
    if (!blob) { formStatus.textContent = 'Could not capture selfie. Try again.'; return; }
    const transfer = new DataTransfer();
    transfer.items.add(new File([blob],'live-selfie.jpg',{type:'image/jpeg'}));
    fileInput.files = transfer.files;
    photo.src = URL.createObjectURL(blob);photo.hidden=false;video.hidden=true;
    captured=true;capture.textContent='Retake selfie';
    updateReady();
});
document.getElementById('attendance-retry-gps').addEventListener('click',startGPS);
document.getElementById('attendance-close').addEventListener('click',closeDialog);
document.getElementById('attendance-cancel').addEventListener('click',closeDialog);
dialog.addEventListener('cancel', () => shutdown());
form.addEventListener('submit',e => {
    updateReady();
    if (submit.disabled) {
        e.preventDefault();
        formStatus.textContent = 'Capture selfie and refresh GPS before submitting.';
        return;
    }
    submit.disabled=true;
    formStatus.textContent='Submitting securely. Please wait…';
    if (watchId !== null) navigator.geolocation.clearWatch(watchId);
});
</script>
@endif
@endsection
