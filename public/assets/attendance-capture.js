// Metrotech HRM Attendance Capture v2.
// Mobile-first, one-tap photo+fresh-GPS, browser-only UX; server validates punches.
// No camera recording, no background GPS, no client-trusted clock or liveness claim.
const screen = document.getElementById('capture-screen');
if (!screen) throw new Error('Attendance capture root missing');
const $ = id => document.getElementById(id);
const video = $('capture-camera');
const cameraCover = $('capture-camera-cover');
const cameraRetry = $('capture-camera-retry');
const gpsChip = $('capture-gps-chip');
const cameraChip = $('capture-camera-chip');
const radiusChip = $('capture-radius-chip');
const accuracyText = $('capture-accuracy');
const distanceText = $('capture-distance');
const submit = $('capture-submit');
const submitLabel = $('capture-submit-label');
const errorBox = $('capture-error');
const menuButton = $('capture-menu-toggle');
const menu = $('capture-nav');
const navBackdrop = $('capture-nav-backdrop');
const mapNode = $('capture-map');
const mapFallback = $('capture-map-fallback');
const cfg = screen.dataset;

const ms = cfg.policy === 'ms';
const site = cfg.siteLat !== '' && cfg.siteLon !== ''
    ? { lat:Number(cfg.siteLat), lon:Number(cfg.siteLon),
        radius:Number(cfg.siteRadius), name:cfg.siteName } : null;
const maxAccuracy = Number(cfg.maxAccuracy || 100);
const actionName = cfg.type === 'out' ? 'Clock Out' : 'Clock In';
let stream = null;
let watch = null;
let latest = null;
let gpsFailure = null;
let gpsGeneration = 0;
let gpsDeadline = null;
let cancelFinalFix = null;
let cameraReady = false;
let submitting = false;
let restarting = false;
let gpsResult = {valid:false,reason:'Waiting for live GPS…',distance:null};
let map = null;
let lib = null;
let mapLoaded = false;
let currentMarker = null;
let siteMarker = null;
let fitted = false;
let mapStarting = false;

function pill(node, message, state) {
    node.className = 'capture-pill' + (state ? ' ' + state : '');
    node.innerHTML = '';
    const dot = document.createElement('span');
    dot.className = 'capture-pill-dot';
    node.append(dot, document.createTextNode(' '+message));
}
function verdict(message, state) {
    radiusChip.textContent = message;
    radiusChip.className = 'capture-verdict '+state;
}
function showError(message) {
    errorBox.textContent = message;
    errorBox.hidden = !message;
}
function metersBetween(lat1, lon1, lat2, lon2) {
    const deg = Math.PI / 180;
    const a = Math.sin((lat2-lat1)*deg/2)**2 +
        Math.cos(lat1*deg)*Math.cos(lat2*deg)*Math.sin((lon2-lon1)*deg/2)**2;
    return 6371000*2*Math.atan2(Math.sqrt(Math.max(0,a)),Math.sqrt(Math.max(0,1-a)));
}
function circle(lat, lon, radius) {
    const result = [];
    for(let i=0;i<=64;i++){
        const a = i*Math.PI*2/64;
        result.push([lon+Math.sin(a)*radius/(111320*Math.max(.1,Math.cos(lat*Math.PI/180))),
                     lat+Math.cos(a)*radius/111320]);
    }
    return {type:'Feature',properties:{},geometry:{type:'Polygon',coordinates:[result]}};
}
function validLocation(p) {
    if (!p || !p.coords) return {valid:false,reason:'Waiting for live GPS…',distance:null};
    const {latitude:lat,longitude:lon,accuracy:acc} = p.coords;
    if (!Number.isFinite(lat) || !Number.isFinite(lon) || !Number.isFinite(acc)
        || lat < -90 || lat > 90 || lon < -180 || lon > 180 || acc <= 0) {
        return {valid:false,reason:'GPS coordinates are unavailable',distance:null};
    }
    const distance = (ms && site) ? metersBetween(lat,lon,site.lat,site.lon) : null;
    if (ms && (!site || !Number.isFinite(site.radius) || site.radius <= 0)) {
        return {valid:false,reason:'Assigned worksite is unavailable',distance:null};
    }
    if (acc > maxAccuracy) {
        return {valid:false,reason:'Improve GPS accuracy',distance};
    }
    if (!Number.isFinite(p.timestamp) || Date.now()-p.timestamp > 75000 || p.timestamp > Date.now()+15000) {
        return {valid:false,reason:'GPS outdated — refresh',distance};
    }
    if (ms && distance > site.radius) {
        return {valid:false,reason:'Outside '+site.radius+' m geofence',distance};
    }
    return {valid:true,reason:ms?'Inside geofence':'Location ready',distance};
}
function refreshReadiness() {
    gpsResult = gpsFailure ? {valid:false,reason:gpsFailure.title,distance:null} : validLocation(latest);
    if (latest?.coords) {
        accuracyText.textContent = '±'+Math.round(latest.coords.accuracy)+' m';
        if (ms) {
            distanceText.textContent = gpsResult.distance === null
                ? 'Checking…' : Math.round(gpsResult.distance).toLocaleString()+' m';
        }
    } else {
        accuracyText.textContent = gpsFailure ? 'Unavailable' : 'Waiting…';
        if (ms) distanceText.textContent = gpsFailure ? 'Unavailable' : 'Locating…';
    }

    if (gpsFailure) pill(gpsChip,'GPS unavailable','bad');
    else if (!latest) pill(gpsChip,'GPS locating','');
    else if (gpsResult.valid) pill(gpsChip,'GPS ready','ok');
    else pill(gpsChip,'GPS needs attention','bad');

    if (cameraReady) pill(cameraChip,'Camera ready','ok');
    else pill(cameraChip,'Camera unavailable','bad');

    if (gpsResult.valid) verdict(gpsResult.reason,'ok');
    else if (latest || gpsFailure) verdict(gpsResult.reason,'bad');
    else verdict('Checking location','pending');

    submit.disabled = submitting || !cameraReady || !gpsResult.valid;
    if (!submitting) {
        submitLabel.textContent = actionName;
        submit.setAttribute('aria-label', actionName + (!cameraReady ? ': enable camera to continue' : !gpsResult.valid ? ': ' + gpsResult.reason : ''));
    }
}
function clearGpsFailure() {
    const previous = gpsFailure;
    gpsFailure = null;
    if (previous && errorBox.textContent === previous.message) showError('');
}
function locationFailure(error) {
    switch (error?.code) {
        case 1: return {title:'Location permission blocked',message:'Location access was denied (GPS 1). Allow location for this website and browser, then tap Refresh GPS.'};
        case 2: return {title:'Location unavailable',message:'Your device could not determine its location (GPS 2). Check Location Services and connectivity, or try near a window, then refresh GPS.'};
        case 3: return {title:'Location timed out',message:'No location was received in time (GPS 3). Check the location prompt, try near a window, then tap Refresh GPS.'};
        default: return {title:'Location unavailable',message:'The browser could not start location access. Reload this page and retry GPS.'};
    }
}
function gpsReceived(p) {
    if (document.hidden || submitting) return;
    clearGpsFailure();
    latest = p;
    refreshReadiness();
    repaintMap();
}
function stopGPS() {
    ++gpsGeneration;
    clearTimeout(gpsDeadline);
    gpsDeadline = null;
    if (watch !== null) navigator.geolocation?.clearWatch(watch);
    watch = null;
    if (cancelFinalFix) cancelFinalFix();
}
function startGPS() {
    stopGPS();
    const generation = gpsGeneration;
    latest = null;
    fitted = false;
    clearGpsFailure();
    const failed = error => {
        if (generation !== gpsGeneration || document.hidden || submitting) return;
        stopGPS();
        latest = null;
        gpsFailure = locationFailure(error);
        showError(gpsFailure.message);
        refreshReadiness();
    };
    if (!window.isSecureContext || !navigator.geolocation) {
        gpsFailure = {title:'Location unavailable',message:'Live location requires HTTPS and a browser that supports geolocation.'};
        showError(gpsFailure.message);
        refreshReadiness();
        return;
    }
    refreshReadiness();
    // An app deadline also covers browsers which never invoke either callback.
    gpsDeadline = setTimeout(() => failed({code:3}), 25000);
    const received = p => {
        if (generation !== gpsGeneration || document.hidden || submitting) return;
        clearTimeout(gpsDeadline);
        gpsDeadline = null;
        gpsReceived(p);
    };
    try {
        // A deliberate one-shot acquisition on each retry, followed by accuracy updates.
        navigator.geolocation.getCurrentPosition(p => {
            if (generation !== gpsGeneration || document.hidden || submitting) return;
            received(p);
            try {
                watch = navigator.geolocation.watchPosition(received, failed,
                    {enableHighAccuracy:true,maximumAge:0,timeout:20000});
            } catch (error) { failed(error); }
        }, failed, {enableHighAccuracy:true,maximumAge:0,timeout:20000});
    } catch (error) { failed(error); }
}
async function startCamera() {
    if (restarting || cameraReady) return;
    restarting = true;
    cameraCover.hidden = false;
    cameraRetry.hidden = true;
    if (!navigator.mediaDevices?.getUserMedia) {
        cameraCover.querySelector('span').textContent = 'Camera needs HTTPS';
        cameraRetry.hidden = false;
        restarting = false;
        refreshReadiness();
        return;
    }
    try {
        const opened = await navigator.mediaDevices.getUserMedia({
            video:{facingMode:'user',width:{ideal:960},height:{ideal:1280}},audio:false
        });
        if (document.hidden) {opened.getTracks().forEach(t=>t.stop());return;}
        stream = opened;
        video.srcObject = opened;
        await video.play();
        cameraReady = true;
        cameraCover.hidden = true;
        cameraRetry.hidden = true;
    } catch(err) {
        cameraReady = false;
        cameraCover.querySelector('span').textContent = 'Camera access required';
        cameraRetry.hidden = false;
        showError('Allow front camera access in your browser. The camera is only used during the attendance check.');
    } finally {
        restarting = false;
        refreshReadiness();
    }
}
function stopCamera() {
    if (stream) stream.getTracks().forEach(t=>t.stop());
    stream = null;
    video.srcObject = null;
    cameraReady = false;
}
function fitMap() {
    if (!map || !mapLoaded || !latest) return;
    const center = [latest.coords.longitude,latest.coords.latitude];
    if (ms && site) {
        const bounds = new lib.LngLatBounds();
        bounds.extend(center).extend([site.lon,site.lat]);
        const height = mapNode.clientHeight;
        const tray = document.querySelector('.capture-bottom').getBoundingClientRect();
        const top = Math.min(100, height * .2);
        const bottom = Math.min(height * .5, height - tray.top + 90);
        map.fitBounds(bounds,{padding:{top,bottom,left:30,right:30},
            maxZoom:17,duration:0});
    } else {
        map.jumpTo({center,zoom:16});
    }
    fitted = true;
}
function repaintMap() {
    if (!map || !mapLoaded || !latest) return;
    const {latitude:lat,longitude:lon,accuracy:acc} = latest.coords;
    if (!currentMarker) currentMarker = new lib.Marker({color:'#1669ca'})
        .setLngLat([lon,lat]).addTo(map);
    else currentMarker.setLngLat([lon,lat]);
    const gpsSource = map.getSource('gps-ring');
    if (gpsSource) gpsSource.setData(circle(lat,lon,Math.max(1,acc)));
    if (!fitted) fitMap();
}
async function startMap() {
    if (cfg.faceUrl) {
        // Do not load third-party scripts on pages processing biometric frames.
        mapFallback.hidden=false;
        return;
    }
    if (mapStarting || map) return;
    mapStarting = true;
    try {
        lib = await import('https://unpkg.com/maplibre-gl@6.15.0/dist/maplibre-gl.mjs');
        if (document.hidden) return;
        map = new lib.Map({
            container:mapNode,
            style:'https://tiles.openfreemap.org/styles/positron',
            center:ms && site ? [site.lon,site.lat] : [106.8,-6.2],
            zoom:15,
            attributionControl: false
        });
        map.on('load',()=>{
            mapLoaded = true;
            map.addSource('gps-ring',{type:'geojson',data:circle(-6.2,106.8,1)});
            map.addLayer({id:'gps-ring-fill',type:'fill',source:'gps-ring',
                paint:{'fill-color':'#1c73d2','fill-opacity':.19}});
            map.addLayer({id:'gps-ring-edge',type:'line',source:'gps-ring',
                paint:{'line-color':'#176acc','line-width':1.7}});
            if (ms && site) {
                map.addSource('worksite-ring',{type:'geojson',data:circle(site.lat,site.lon,site.radius)});
                map.addLayer({id:'worksite-ring-fill',type:'fill',source:'worksite-ring',
                    paint:{'fill-color':'#00a494','fill-opacity':.14}});
                map.addLayer({id:'worksite-ring-edge',type:'line',source:'worksite-ring',
                    paint:{'line-color':'#00a494','line-width':2.5,'line-dasharray':[3,2]}});
                siteMarker = new lib.Marker({color:'#00a494'})
                    .setLngLat([site.lon,site.lat]).addTo(map);
            }
            repaintMap();
        });
        map.on('error',()=>{
            if (!mapLoaded) mapFallback.hidden = false;
        });
    } catch (_) {
        mapFallback.hidden = false;
    } finally {
        mapStarting = false;
    }
}
function stopMap() {
    if (map) map.remove();
    map = null;currentMarker = null;siteMarker = null;mapLoaded = false;fitted = false;
}
function navOpen(open) {
    menu.classList.toggle('open',open);
    navBackdrop.hidden = !open;
    menu.inert = !open;
    menuButton.setAttribute('aria-expanded',String(open));
    if (open) $('capture-menu-close').focus();
    else menuButton.focus();
}
menuButton.addEventListener('click',()=>navOpen(!menu.classList.contains('open')));
$('capture-menu-close').addEventListener('click',()=>navOpen(false));
navBackdrop.addEventListener('click',()=>navOpen(false));
document.addEventListener('keydown',e=>{if(e.key==='Escape' && menu.classList.contains('open'))navOpen(false);});
$('capture-retry-gps').addEventListener('click',()=>{showError('');startGPS();});
cameraRetry.addEventListener('click',()=>{showError('');startCamera();});

function newFix() {
    return new Promise((resolve,reject)=>{
        if (!navigator.geolocation) return reject(new Error('GPS not supported'));
        let settled = false;
        let timer;
        const finish = (error, position) => {
            if (settled) return;
            settled = true;
            clearTimeout(timer);
            cancelFinalFix = null;
            if (error) reject(error); else resolve(position);
        };
        cancelFinalFix = () => finish(new Error('Location check interrupted. Return to this page and retry.'));
        timer = setTimeout(() => finish(new Error(locationFailure({code:3}).message)), 25000);
        try {
            navigator.geolocation.getCurrentPosition(p => finish(null,p),
                error => finish(new Error(locationFailure(error).message)),
                {enableHighAccuracy:true,maximumAge:0,timeout:20000});
        } catch (error) { finish(error); }
    });
}
function captureImage() {
    if (!stream || !cameraReady || video.readyState < 2 || !video.videoWidth || !video.videoHeight) {
        return Promise.reject(new Error('Camera preview is not ready'));
    }
    const canvas = document.createElement('canvas');
    const scale = Math.min(1,960/Math.max(video.videoWidth,video.videoHeight));
    canvas.width = Math.max(1,Math.round(video.videoWidth*scale));
    canvas.height = Math.max(1,Math.round(video.videoHeight*scale));
    canvas.getContext('2d').drawImage(video,0,0,canvas.width,canvas.height);
    return new Promise((resolve,reject)=>{
        canvas.toBlob(blob=>blob ? resolve(blob) : reject(new Error('Selfie capture failed')),
            'image/jpeg',.78);
    });
}
async function punch() {
    if (submitting || !cameraReady || !gpsResult.valid) return;
    submitting=true;
    let completed = false;
    submitLabel.textContent='Checking…';
    submit.disabled=true;
    showError('');
    const prepared = cfg.faceUrl
        ? import('./face-pilot.js?v=3').then(module=>module.prepareFace()).catch(()=>null)
        : null;
    try {
        // The fresh fix must pass before any selfie or face challenge.
        const finalPosition = await newFix();
        latest = finalPosition;
        refreshReadiness();
        repaintMap();
        gpsResult = validLocation(finalPosition);
        if (!gpsResult.valid) throw new Error(gpsResult.reason+'. Move or refresh GPS before retrying.');
        if (!cameraReady) throw new Error('Front camera is unavailable. Retry camera.');
        const selfie = cfg.faceUrl ? null : await captureImage();
        if (selfie && (selfie.size < 100 || selfie.size > 2097152))
            throw new Error('Camera image exceeds 2 MB. Try again.');

        const form = new FormData();
        form.append('shift_assignment_id',cfg.shiftId);
        form.append('type',cfg.type);
        form.append('latitude',finalPosition.coords.latitude.toFixed(7));
        form.append('longitude',finalPosition.coords.longitude.toFixed(7));
        form.append('accuracy_m',String(finalPosition.coords.accuracy));
        form.append('position_time_ms',String(finalPosition.timestamp));
        const unpaidBreak = document.getElementById('capture-break');
        if (cfg.type === 'out' && unpaidBreak) {
            if (!unpaidBreak.reportValidity()) return;
            form.append('unpaid_break_minutes', unpaidBreak.value);
        }
        if (prepared) {
            submitLabel.textContent='Preparing face check…';
            const face=await prepared;
            if (!face) throw new Error('Face check unavailable. Retry or contact HR.');
            if (document.hidden || !cameraReady) throw new Error('Reopen the camera and retry.');
            await face.run(video, form, cfg.faceUrl, cfg.type, cfg.shiftId,
                document.querySelector('meta[name="csrf-token"]').content,
                message => { submitLabel.textContent = message; });
        } else {
            form.append('selfie',selfie,'live-camera-selfie.jpg');
        }

        submitLabel.textContent='Saving…';
        // Only the selected evidence method is submitted, never a background recording.
        const response = await fetch(cfg.punchUrl,{
            method:'POST',credentials:'same-origin',
            headers:{
                'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content,
                'Accept':'application/json',
                'X-Requested-With':'XMLHttpRequest'
            },
            body:form
        });
        if (response.redirected && response.ok) {
            const dest = new URL(response.url,location.href);
            completed = true;
            submitLabel.textContent = 'Saved — returning…';
            window.location.assign(dest.pathname.startsWith('/login') ? dest.href : cfg.returnUrl);
            return;
        }
        if (response.ok) {
            const result = await response.json();
            completed = true;
            submitLabel.textContent = 'Saved — returning…';
            window.location.assign(result.redirect || cfg.returnUrl);
            return;
        }
        let message = 'Server rejected attendance. Check your shift and try again.';
        try {
            const body = await response.json();
            message = Object.values(body.errors || {}).flat().join(' ') || body.message || message;
        } catch(_) {
            if (response.status===419) message='Session expired. Go back and sign in again.';
        }
        throw new Error(message);
    } catch(error) {
        const message = error instanceof TypeError
            ? 'Network response is uncertain. Check My Attendance before trying again.'
            : error?.message || 'Unable to confirm attendance. Check My Attendance before retrying.';
        showError(message);
    } finally {
        prepared?.then(face=>face?.close());
        if (!completed) submitting=false;
        refreshReadiness();
    }
}
submit.addEventListener('click',punch);

function updateClock() {
    $('capture-time').textContent=new Intl.DateTimeFormat('en-GB',{
        timeZone:'Asia/Jakarta',hour:'2-digit',minute:'2-digit',hourCycle:'h23'
    }).format(new Date())+' WIB';
    if (!submitting) refreshReadiness();
}
updateClock();
let tick=setInterval(updateClock,1000);
// Keep attribution clear of the tray when details/errors change its height.
const trayObserver = new ResizeObserver(() => {
    const tray = document.querySelector('.capture-bottom');
    screen.style.setProperty('--capture-tray-height', (tray.offsetHeight + 12) + 'px');
});
trayObserver.observe(document.querySelector('.capture-bottom'));
function shutDown() {stopGPS();stopCamera();stopMap();clearInterval(tick);tick=null;trayObserver.disconnect();}
document.addEventListener('visibilitychange',()=>{
    if (document.hidden) {stopGPS();stopCamera();refreshReadiness();}
    else if (!submitting) {startCamera();startGPS();if(map)map.resize();else startMap();}
});
window.addEventListener('pagehide',shutDown);
window.addEventListener('pageshow',event=>{
    if (!event.persisted) return;
    updateClock();
    if (tick === null) tick = setInterval(updateClock,1000);
    trayObserver.observe(document.querySelector('.capture-bottom'));
    if (!document.hidden && !submitting) {
        startCamera();startGPS();startMap();
    }
});
startCamera();
startGPS();
startMap();


