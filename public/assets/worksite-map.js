const root = document.querySelector('[data-worksite-picker]');
if (root) {
    const latitude = document.getElementById('latitude');
    const longitude = document.getElementById('longitude');
    const status = document.getElementById('worksite-map-status');
    const centreButton = document.getElementById('worksite-pick-center');
    const locateButton = document.getElementById('worksite-locate');
    let map = null, marker = null, lib = null;

    function coordinates() {
        if (!latitude.value.trim() || !longitude.value.trim()) return null;
        const lat = Number(latitude.value), lng = Number(longitude.value);
        return Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180
            ? [lng, lat] : null;
    }
    function showMarker(point) {
        if (!map || !lib) return;
        if (!marker) {
            marker = new lib.Marker({color: '#156bc4', draggable: true}).setLngLat(point).addTo(map);
            marker.on('dragend', () => {
                const position = marker.getLngLat();
                selectPoint(position.lng, position.lat);
            });
        } else marker.setLngLat(point);
    }
    function selectPoint(lng, lat) {
        if (!Number.isFinite(lng) || !Number.isFinite(lat) || Math.abs(lat) > 90) return;
        // Map world copies may return a longitude outside the valid database range.
        lng = ((lng + 180) % 360 + 360) % 360 - 180;
        latitude.value = lat.toFixed(6);
        longitude.value = lng.toFixed(6);
        [latitude, longitude].forEach(input => input.dispatchEvent(new Event('input', {bubbles: true})));
        showMarker([lng, lat]);
        status.textContent = 'Point selected';
    }
    [latitude, longitude].forEach(input => input.addEventListener('change', () => {
        const point = coordinates();
        if (!point) {
            marker?.remove(); marker = null;
            status.textContent = 'Enter valid coordinates or pick a point.';
            return;
        }
        showMarker(point);
        map?.jumpTo({center: point});
    }));
    centreButton.addEventListener('click', () => {
        if (!map) return;
        const point = map.getCenter();
        selectPoint(point.lng, point.lat);
    });
    locateButton.addEventListener('click', () => {
        if (!navigator.geolocation) { status.textContent = 'Location unavailable. Pick a point on the map.'; return; }
        locateButton.disabled = true;
        status.textContent = 'Finding your location…';
        navigator.geolocation.getCurrentPosition(position => {
            locateButton.disabled = false;
            selectPoint(position.coords.longitude, position.coords.latitude);
            map?.jumpTo({center: coordinates(), zoom: 16});
        }, () => {
            locateButton.disabled = false;
            status.textContent = 'Location unavailable. Pick a point on the map.';
        }, {enableHighAccuracy: true, timeout: 10000, maximumAge: 0});
    });
    try {
        lib = await import('https://unpkg.com/maplibre-gl@6.15.0/dist/maplibre-gl.mjs');
        const initial = coordinates();
        map = new lib.Map({container: 'worksite-map', style: 'https://tiles.openfreemap.org/styles/positron',
            center: initial || [106.8272, -6.1754], zoom: initial ? 16 : 11, attributionControl: {customAttribution: ''}});
        map.addControl(new lib.NavigationControl({showCompass: false}));
        if (initial) showMarker(initial);
        map.on('load', () => { centreButton.disabled = false; });
        map.on('click', event => selectPoint(event.lngLat.lng, event.lngLat.lat));
        map.on('error', () => { status.textContent = 'Map unavailable. Coordinates can still be entered below the address.'; });
    } catch (_) {
        status.textContent = 'Map unavailable. Enter coordinates below the address.';
    }
}
