# Metrotech HRM — Batch 2 Attendance Engine

**Status: implemented in DEV branch, CI green; not a production rollout.**  
Issue tracker: https://github.com/tsaeeeee/Metrotech-HRM/issues/2  
Source: branch `feature/hrm-v1-foundation`.

## Implemented code

- Employee & Team Lead self-service `/my/attendance`; Schedule-based Clock In and Clock Out.
- Server-owned UTC punch timestamps, logical work date from assigned shift, support for late/overnight windows. Server rejects cancelled/foreign shifts, duplicate IN and OUT, missing IN, stale GPS, inactive employee or changed team.
- MS: active worksite on each IN/OUT, server Haversine distance and worksite accuracy/radius validation. Mobile: high-accuracy GPS both punches, flexible location, 480 elapsed minute minimum (breaks included). Early OUT is recorded as `insufficient_hours`, not discarded.
- Browser uses `getUserMedia` camera with on-demand selfie capture, `watchPosition` high-accuracy GPS while the punch screen is open. No background tracking. Photo cannot be selected from phone gallery using the intended UI. **A modified client can still forge images/GPS; this is not liveness verification.**
- Backend decodes then JPEG re-encodes images with GD, restricts type/dimensions/size, strips metadata and writes random paths on local private disk. Evidence access is authenticated and scoped to Employee owner, HR, Executive or current Team Lead of the session's team. Files returned `private, no-store` with CSP-neutral `nosniff`.
- Scoped Attendance Records for HR/Executive and Team Lead with private evidence viewer and on-demand map of **recorded IN/OUT points only**.
- Map: MapLibre GL JS (module loaded on demand), OpenFreeMap Positron. Map outages do not disable GPS capture or server validation; fallback raw coordinates.
- `hrm:prune-attendance-evidence` deletes photos older than 30 days, keeps timestamps/GPS/hash/status metadata and marks private path `expired`. Supports `--dry-run`. Schedule is defined for 03:00 Asia/Jakarta **but will not run without cron/systemd invoking Laravel schedule:run**.
- **Pilot gate default OFF** via `HRM_ATTENDANCE_PILOT_ENABLED=false` and empty `HRM_ATTENDANCE_PILOT_EMAILS`; only explicitly allowlisted dummy accounts can store punches. HR admin/systems not allowlisted will see disabled pilot status. No production-wide enable configuration implemented in code.

## Preflight before deployment (MUST)

1. Do not deploy when uncommitted changes exist. Verify branch and CI SHA.
2. Back up `database/database.sqlite` with Python sqlite3 online backup API and `PRAGMA quick_check`; back up .env (chmod 600).
3. Docker image now includes PHP GD. Build image and run CI test suite on GitHub. No new database schema migration required; existing `000005` schema stores punches.
4. Leave pilot OFF after initial deployment; **no real employee photos or GPS** until signed-off runtime/access/privacy testing.
5. Confirm HRM app stays on `127.0.0.1:18091` behind dedicated Nginx HTTPS vhost and other apps remain untouched. Check Laravel CSRF/cookie/role behavior.

## Enable dummy pilot ONLY after verifying preflight

Edit local `/opt/metrotech-hrm-v1/.env` (never commit or paste .env contents):

```ini
HRM_ATTENDANCE_PILOT_ENABLED=true
HRM_ATTENDANCE_PILOT_EMAILS=hrm-test@example.invalid
```

Use an actual **dummy account email**. Restart **only** HRM container after editing .env:

```sh
docker compose -f compose.v1.yml up -d --force-recreate --no-deps app
```

If a dummy employee has no valid current shift in Schedule, button will be hidden as 'Outside punch window'. Create an upcoming shift before testing, and use the browser at its shift time; **do not change host clock or real schedule to simulate time**. For deterministic time acceptance use CI tests.

## UAT checklist (dummy data)

- [ ] Employee dummy login; MY Attendance screen shows correct assigned shift, code, team, worksite and logical work date.
- [ ] Camera permission and JPEG capture works on iOS Safari / Android Chrome; retake works, no gallery selection in UI.
- [ ] GPS accuracy and map marker + MS geofence ring and worksite marker are visible; attribution is present.
- [ ] Disable camera/GPS permission; punch must NOT succeed.
- [ ] MS inside radius/accurate: IN success; outside radius or inaccurate GPS: rejected without DB punch.
- [ ] Mobile GPS accurate anywhere: IN and OUT; early OUT is saved and flagged; 480-minute validation in CI.
- [ ] Double IN, double OUT, OUT without IN, cancelled shift, spoofed/stale location, employee ID mismatch denied.
- [ ] Overnight shift logical date/time and account deactivation handling.
- [ ] HR/Team Lead scoped review shows only authorized records; photo never available without authorization and has private no-store headers.
- [ ] Disable map network: textual coordinates remain, camera+GPS can still submit if server location passes.
- [ ] Run prune dry run; arrange daily `php artisan schedule:run` runner on host and verify photo expires after 30d while preserving metadata. No claim of automatic deletion before scheduler enabled.
- [ ] Verify Nginx proxy forwarded headers, request body max size, TLS and CSRF, security logging and evidence backups. Replace PHP built-in dev server with production-capable application runtime.

## Explicit outstanding / next gate

- [ ] Tested selfie *liveness* and device/GPS anti-spoof checks. Browser-only selfie camera and reported GPS cannot prove live human, device integrity or location authenticity. For sensitive production attendance, add mobile attestation or a documented review/anomaly policy.
- [ ] Production PHP runtime (current Compose uses `php artisan serve`), staff privacy notices, retention scheduler runner, backup/restore plan and incident handling.
- [ ] E2E browser tests on actual phones. CI backend tests are not browser camera/GPS tests.
- [ ] Timezone/edge scenarios with actual MS and Mobile rosters, exception handling and HR supervised correction flow (Batch 3).
- [ ] Load testing, performance, rate limits and image storage capacity before staff onboarding.
- [ ] Only then authorize production staff accounts. Keep Batch 2 issue open until these gates pass.

## Dependencies and attribution

MapLibre GL JS documentation: https://maplibre.org/maplibre-gl-js/docs/  
OpenFreeMap styles: https://openfreemap.org/quick_start/  
OpenFreeMap Positron: https://tiles.openfreemap.org/styles/positron  
OpenStreetMap attribution must remain visible. Map tiles are a third-party request; never put private employee identifiers or raw coordinates in a map tile URL.
