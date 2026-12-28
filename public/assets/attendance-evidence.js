const dialog = document.getElementById('attendance-review-dialog');
const mapNode = document.getElementById('attendance-review-map');
const photo = document.getElementById('evidence-photo');
const photoStatus = document.getElementById('evidence-photo-status');
const mapStatus = document.getElementById('evidence-map-status');
const tabs = [...document.querySelectorAll('[data-evidence-type]')];
let points = [], map = null, revision = 0, opener = null;

function clearMedia() {
    revision++;
    if (map) { map.remove(); map = null; }
    mapNode.replaceChildren();
    photo.onload = photo.onerror = null;
    photo.removeAttribute('src');
    photo.hidden = true;
}

async function showPunch(type) {
    clearMedia();
    const current = revision;
    const point = points.find(p => p.type === type);
    tabs.forEach(tab => tab.setAttribute('aria-pressed', String(tab.dataset.evidenceType === type)));
    if (!point) return;
    document.getElementById('evidence-time').textContent = point.type + ' · ' + point.time;
    document.getElementById('attendance-review-points').textContent =
        point.latitude.toFixed(6) + ', ' + point.longitude.toFixed(6) + ' · ±' + point.accuracy_m + ' m';
    photoStatus.textContent = point.verified ? 'Face verified · No photo stored' : (point.photo ? 'Loading photo…' : 'Photo expired');
    if (point.photo) {
        photo.alt = (type === 'IN' ? 'Clock In' : 'Clock Out') + ' selfie';
        photo.onload = () => {
            if (current !== revision) return;
            photo.hidden = false;
            photoStatus.textContent = '';
        };
        photo.onerror = () => {
            if (current === revision) photoStatus.textContent = 'Photo unavailable';
        };
        photo.src = point.photo;
    }
    mapStatus.textContent = 'Loading map…';
    try {
        const lib = await import('https://unpkg.com/maplibre-gl@6.15.0/dist/maplibre-gl.mjs');
        if (current !== revision || !dialog.open) return;
        map = new lib.Map({
            container: mapNode, style: 'https://tiles.openfreemap.org/styles/positron',
            center: [point.longitude, point.latitude], zoom: 16, attributionControl: false
        });
        new lib.Marker({color: type === 'IN' ? '#156bc4' : '#0e9c8d'})
            .setLngLat([point.longitude, point.latitude]).addTo(map);
        map.on('load', () => { if (current === revision) mapStatus.textContent = ''; });
        map.on('error', () => {
            if (current === revision) mapStatus.textContent = 'Map unavailable. Coordinates shown below.';
        });
    } catch (_) {
        if (current === revision) mapStatus.textContent = 'Map unavailable. Coordinates shown below.';
    }
}

document.querySelectorAll('[data-view-evidence]').forEach(button => button.addEventListener('click', () => {
    points = JSON.parse(button.dataset.points || '[]').filter(p =>
        Number.isFinite(p.latitude) && Number.isFinite(p.longitude));
    if (!points.length) return;
    opener = button;
    document.getElementById('attendance-review-person').textContent = button.dataset.employee;
    tabs.forEach(tab => { tab.disabled = !points.some(p => p.type === tab.dataset.evidenceType); });
    dialog.showModal();
    showPunch(points[0].type);
}));
tabs.forEach(tab => tab.addEventListener('click', () => showPunch(tab.dataset.evidenceType)));
document.getElementById('attendance-review-close').addEventListener('click', () => dialog.close());
dialog.addEventListener('close', () => { clearMedia(); points = []; opener?.focus(); });
dialog.addEventListener('click', event => {
    if (event.target !== dialog) return;
    const bounds = dialog.getBoundingClientRect();
    if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
});
