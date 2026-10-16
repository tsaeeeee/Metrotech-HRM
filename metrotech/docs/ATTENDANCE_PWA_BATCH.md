# Metrotech HRM — Mobile Attendance / PWA Preflight

## What the current batch adds
- Metrotech HRM is installable as a PWA on supported mobile browsers using
  a manifest, SVG and 192/512 PNG icons, and a scoped service worker.
- The service worker deliberately has **no fetch handler** or offline HR data
  cache. HRM requires network connectivity and still uses Horilla sessions.
- Attendance page has a front-camera preview, JPEG selfie capture, GPS
  acquisition with high accuracy enabled, and a server-side validation form.
- HTTPS, active authenticated Horilla user, active linked employee, and CSRF
  are required for the preflight endpoint.
- Backend validates upload type, JPEG content, dimensions, 500 KB maximum,
  finite coordinates, GPS accuracy (within 100 m), and a strict geofence.
- Office geofence is configured server-side with coordinates and radius;
  missing or invalid configuration fails closed.
- **No Horilla Attendance or AttendanceActivity record is created.**
  No punch timestamps or selfies are persisted, and preflight is NOT a
  clock-in/out, proof of attendance, pay-hours, or weekly timesheet entry.

## Geofence config for a future dev setup
The web service expects these variables in `.env.metrotech`:
- `METROTECH_ATTENDANCE_OFFICE_LAT` — decimal office latitude
- `METROTECH_ATTENDANCE_OFFICE_LON` — decimal office longitude
- `METROTECH_ATTENDANCE_OFFICE_RADIUS_M` — radius in meters (25–2000; default 250)

Choose verified OFFICE coordinates with the owner, not an employee's
personal/home address. The dev Compose overlay passes these through to the web
container. A bad or absent config deliberately stops validation. Geofence
validation does not prove that a phone's location is authentic: GPS spoofing
is possible and device-side captures can be manipulated.

## Security considerations before activating actual clock-in/out
1. Define policy for worksites, rotating field technicians, optional remote
   locations, GPS jitter, absence of GPS indoors, and timezones.
2. Audit Horilla's `AttendanceActivity` and `Attendance` creation, shift
   assignment, calculation and approval behavior, especially overnight work.
3. Build encrypted/private employee selfie retention with explicit access
   controls, retention/deletion policy, and no publicly served media route.
4. Enforce server timestamps, per-user active-session concurrency prevention,
   company isolation, geofence authorization and anti-replay controls.
5. Add audit logs, weekly owner approval and exception handling before any
   payroll synchronization.
6. Test HR/Employee roles and denial of cross-company access in integration
   tests; dummy employee accounts are not activated by this batch.

## How to ship
- Push to `metrotech-dev` triggers GitHub Actions automatically; build must
  finish green before pulling the SHA image.
- On the shared dev VM (WMS, Beszel, Akamai Alarm share this host):
  `cd /opt/metrotech-hrm && git pull --ff-only origin metrotech-dev && bash metrotech/deploy/upgrade-dev.sh`
- Script checks >=2GB available, backs up HRM DB, updates only HRM web,
  checks HTTPS/health. No data deletion and no schema migrations.

## Batch smoke test
1. PWA manifest `/metrotech/pwa/manifest.webmanifest` gives HTTP 200.
2. PWA worker `/metrotech/pwa/sw.js` gives HTTP 200 with JS content type.
3. On a mobile browser open Attendance and tap **Open Front Camera**.
4. Grant camera permission, tap **Take Selfie**, and check image preview.
5. Tap **Retake** and confirm camera permission/device behavior.
6. Tap **Get My Location** and verify the accuracy text appears.
7. Without office coordinates, **Validate Device & Office** should show
   'Office geofence is not configured.' and must not create attendance.
8. With authorized dev office coordinates only, try in-range vs out-of-range
   GPS; in range reports 'preflight passed' **not 'clock in successful'**.
9. Refresh Attendance, verify the original Horilla read-only history remains
   unchanged; no salary/employee-account activation.
10. PWA install (Add to Home Screen) works in a supported mobile browser.
    Offline authenticated data are not cached.
11. Check `/health/` = 200 and legacy `/payroll/` = 403, and no unrelated
    containers were recreated.
