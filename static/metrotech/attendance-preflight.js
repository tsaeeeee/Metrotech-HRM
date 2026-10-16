/* Camera + GPS preview; intentionally never creates an attendance record. */
(() => {
  "use strict";
  const form = document.getElementById("mt-att-preflight");
  if (!form) return;
  const byId = id => document.getElementById(id);
  const video = byId("mt-att-video"), photo = byId("mt-att-photo");
  const canvas = byId("mt-att-canvas"), info = byId("mt-att-location");
  const message = byId("mt-att-result"), submit = byId("mt-att-validate");
  const open = byId("mt-att-open-camera"), take = byId("mt-att-take-photo");
  const retake = byId("mt-att-retake"), locate = byId("mt-att-get-gps");
  let stream = null, blob = null, coords = null, photoUrl = null;
  let photoTimestamp = null, gpsTimestamp = null;
  const siteSelect = byId("mt-att-worksite");
  const announce = text => { message.textContent = text; };
  const sync = () => { submit.disabled = !(blob && coords); };
  const stop = () => {
    if (stream) stream.getTracks().forEach(track => track.stop());
    stream = null;
    take.disabled = true;
  };
  const clearPhoto = () => {
    blob = null;
    photoTimestamp = null;
    photo.hidden = true;
    if (photoUrl) URL.revokeObjectURL(photoUrl);
    photoUrl = null;
    retake.disabled = true;
    sync();
  };
  open.addEventListener("click", async () => {
    announce("");
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      announce("Front camera is unavailable. Use a current mobile browser over HTTPS.");
      return;
    }
    stop(); clearPhoto();
    try {
      stream = await navigator.mediaDevices.getUserMedia({
        audio: false,
        video: {facingMode: "user", width: {ideal: 640}, height: {ideal: 480}}
      });
      video.srcObject = stream;
      video.hidden = false;
      take.disabled = false;
    } catch (_) {
      announce("Camera permission denied or camera unavailable. Check browser settings.");
    }
  });
  take.addEventListener("click", () => {
    if (!stream || video.readyState < 2) { announce("Wait for the camera preview."); return; }
    canvas.width = 640; canvas.height = 480;
    const ctx = canvas.getContext("2d");
    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
    canvas.toBlob(file => {
      if (!file) { announce("Could not capture selfie."); return; }
      blob = file;
      photoTimestamp = Date.now();
      if (photoUrl) URL.revokeObjectURL(photoUrl);
      photoUrl = URL.createObjectURL(file);
      photo.src = photoUrl;
      photo.hidden = false;
      video.hidden = true;
      retake.disabled = false;
      stop();
      sync();
      announce("Selfie captured for preview only.");
    }, "image/jpeg", 0.75);
  });
  retake.addEventListener("click", () => {
    clearPhoto();
    open.click();
  });
  locate.addEventListener("click", () => {
    announce("");
    coords = null; gpsTimestamp = null; sync();
    if (!navigator.geolocation) { info.textContent = "GPS location is unavailable."; return; }
    info.textContent = "Acquiring GPS location…";
    navigator.geolocation.getCurrentPosition(
      location => {
        gpsTimestamp = location.timestamp;
        coords = {
          latitude: location.coords.latitude,
          longitude: location.coords.longitude,
          accuracy: location.coords.accuracy
        };
        info.textContent = "GPS captured · accuracy ±" + Math.round(coords.accuracy) + " m";
        sync();
      },
      () => { info.textContent = "Location permission denied or timed out."; },
      { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
    );
  });
  form.addEventListener("submit", async event => {
    event.preventDefault();
    if (!blob || !coords) return;
    submit.disabled = true;
    announce("Validating device and office location…");
    const payload = new FormData();
    payload.append("selfie", blob, "attendance-preview.jpg");
    payload.append("latitude", String(coords.latitude));
    payload.append("longitude", String(coords.longitude));
    payload.append("accuracy", String(coords.accuracy));
    if (siteSelect && siteSelect.value) payload.append("worksite_id", siteSelect.value);
    const csrf = form.querySelector("input[name=csrfmiddlewaretoken]");
    try {
      const response = await fetch(form.dataset.endpoint, {
        method: "POST", credentials: "same-origin",
        headers: csrf ? {"X-CSRFToken": csrf.value} : {},
        body: payload, cache: "no-store"
      });
      const result = await response.json();
      announce(result.message || "Unable to validate attendance setup.");
    } catch (_) {
      announce("Network request failed. No attendance was recorded.");
    } finally { sync(); }
  });
  // Staged capture is opt-in and server-authorized; preflight remains unchanged.
  const stagedButtons = document.querySelectorAll("[data-staged-punch]");
  const stagedFeedback = byId("mt-stage-feedback");
  stagedButtons.forEach(button => {
    button.addEventListener("click", async () => {
      if (!blob || !coords || !photoTimestamp || !gpsTimestamp || !siteSelect || !siteSelect.value) {
        announce("Capture a new selfie and obtain a fresh GPS fix before Clock In/Out.");
        return;
      }
      const label = button.dataset.stagedPunch === "in" ? "Clock In" : "Clock Out";
      if (!window.confirm("Submit staged " + label + "? This is NOT official Horilla attendance or payroll.")) return;
      stagedButtons.forEach(el => { el.disabled = true; });
      stagedFeedback.textContent = "Saving encrypted evidence and server timestamp…";
      const data = new FormData();
      data.append("action", button.dataset.stagedPunch);
      data.append("selfie", blob, "staged-selfie.jpg");
      data.append("latitude", String(coords.latitude));
      data.append("longitude", String(coords.longitude));
      data.append("accuracy", String(coords.accuracy));
      data.append("worksite_id", siteSelect.value);
      data.append("gps_timestamp_ms", String(gpsTimestamp));
      data.append("photo_timestamp_ms", String(photoTimestamp));
      const csrf = form.querySelector("input[name=csrfmiddlewaretoken]");
      try {
        const response = await fetch(form.dataset.punchEndpoint, {
          method: "POST", credentials: "same-origin",
          headers: csrf ? {"X-CSRFToken": csrf.value} : {},
          body: data, cache: "no-store"
        });
        const result = await response.json();
        stagedFeedback.textContent = result.message || "Unable to save staged punch.";
        if (result.ok) {
          clearPhoto();
          coords = null;
          gpsTimestamp = null;
          info.textContent = "Acquire a new GPS fix for the next action.";
          window.location.reload();
        }
      } catch (_) {
        stagedFeedback.textContent = "Network failure. Check punch history before retrying.";
      } finally {
        stagedButtons.forEach(el => { el.disabled = false; });
      }
    });
  });
  document.addEventListener("visibilitychange", () => {
    if (document.hidden) stop();
  });
  window.addEventListener("pagehide", () => {
    stop(); if (photoUrl) URL.revokeObjectURL(photoUrl);
  });
})();
