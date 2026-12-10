# Metrotech HRM v1

Internal HR management platform for PT Metro Tech Global.

**Current guide:** [HRM setup and approval flow](docs/HRM_FLOW_AND_SETUP.md). The app includes employee access, attendance, leave, Payroll, personal calendar and dashboards. Weekly Timesheet submissions are retired; attendance exceptions use Attendance requests. Organization follows Division → Department → Position. Requests go directly to one assigned Team Leader or Group Leader for a final decision, including Payroll; Executive has read-only visibility and notifications.

## Branch policy
- `main`: safe repository landing branch, historical scaffolding.
- `metrotech-dev`: archived legacy Horilla implementation. Do not merge to or deploy as HRM v1.
- `feature/hrm-v1-foundation`: independently authored Metrotech Laravel v1 and specification.

The separate Attendly instance deployed on the dev VM is a reference POC only. No Attendly source or demo records are imported. Laravel framework/starter files are from the official `laravel/laravel` 13.x skeleton (MIT); Metrotech source is private and proprietary.

## Delivered
- Email/password authentication and POST logout with CSRF and rate limiting.
- No self-registration; no hardcoded default admin password or default demo data.
- `hrm:admin` interactive bootstrap, minimum 12-character password.
- Four server-side role scopes: `executive`, `hr_admin`, `team_lead`, `employee`.
- HR/Admin create/edit/activate/archive Department, Position (linked to Department), and Worksite (coordinates, GPS radius/accuracy, timezone); Executive read-only.
- Master data edits are audit-logged. Team Lead and Employee cannot read the unscoped company master registry.
- HR/Admin manage Employee profiles (employee number, full name, work email, position/department, active status), create Teams with immutable MS/Mobile policies after first assignment, and transfer employees between teams with effective-dated membership history.
- Executive read-only; team and department **never automatically grant system privileges**.
- Creating an active Employee profile provisions an inactive employee account and queues a single-use, 24-hour activation link. User Access shows delivery status and lets HR renew invitations. The account becomes active after the recipient sets a password.
- HR/Executive dashboards show actual counts for Departments, Positions, Employees, Teams, Worksites, Shift Templates and scheduled Shifts.
- HR/Admin manage Shift Templates and per-employee roster assignments (MS worksite required; Mobile worksite-free and planned shift >= 8 hours); overnight shifts, UTC window snapshots, overlap rejection, cancellation/restoration history and limited read-only Executive views.
- Each role gets a separate dashboard endpoint, with other role routes returning HTTP 403.
- Original Metrotech logo/favicon referenced from the owned EMS design system; local CSS, no browser UI CDN.
- Automated auth/role unit and feature tests via GitHub Actions.
- Isolated app, payroll/notification worker and calendar scheduler services, SQLite mount, loopback-only app port `18091` (NOT the existing Attendly service on `18089`).

## Deploy on Metrotech Dev VM (after CI passes)

These steps create **a new directory**. The existing Attendly POC and Horilla stacks are untouched.

```bash
cd /opt
git clone --branch feature/hrm-v1-foundation https://github.com/tsaeeeee/Metrotech-HRM.git metrotech-hrm-v1
cd /opt/metrotech-hrm-v1
cp .env.example .env
chmod 600 .env
python3 - <<'PY'
from pathlib import Path
import secrets, base64
p = Path('.env')
key = 'base64:' + base64.b64encode(secrets.token_bytes(32)).decode()
rows = p.read_text().splitlines()
p.write_text('\n'.join(('APP_KEY='+key) if x.startswith('APP_KEY=') else x for x in rows)+'\n')
p.chmod(0o600)
print('APP_KEY created locally')
PY
touch database/database.sqlite
docker compose -f compose.v1.yml config --quiet
docker compose -f compose.v1.yml build app
docker compose -f compose.v1.yml run --rm --no-deps app php artisan migrate --force
docker compose -f compose.v1.yml run --rm --no-deps app php artisan hrm:admin
docker compose -f compose.v1.yml up -d --no-build app
docker compose -f compose.v1.yml ps
curl -I --max-time 10 http://127.0.0.1:18091/login
```

**Admin bootstrap:** `hrm:admin` prompts interactively for display name, email, password and confirmation. Do not share the password in chat or put it into shell history.

The Compose service is intentionally bound to `127.0.0.1:18091`; publish it through an HTTPS reverse proxy with access restrictions before remote/mobile testing. **Do not expose plain HTTP IP:port publicly to log in or store HR evidence.**

`php artisan serve` is strictly a development POC runtime, not a production web server. For actual production, use a suitable HTTP server with PHP-FPM, secure cookies, TLS, limits, monitoring and backups. Dependencies are currently resolved on installation; a reviewed `composer.lock` must be committed before production.

## Design and scope
- [Agreed product rules](docs/PRODUCT_SPEC.md)
- [Modular architecture](docs/ARCHITECTURE.md)
- [Metrotech UI direction](docs/DESIGN_SYSTEM.md)
- [Phased implementation](docs/IMPLEMENTATION_PLAN.md)
- [Scheduling & roster flow](docs/SCHEDULING.md)

## Security and sensitive data
Never commit real employee photos, GPS coordinates, salaries, backups or credentials. POC has not passed a security audit. Shift/night-shift logic, evidence retention and role-specific payroll access are planned but not delivered.


## Updating a running v1 development VM

Existing `/opt/metrotech-hrm-v1/.env` and SQLite file must be preserved. If the local tracked `compose.v1.yml` was adjusted to a public port, leave it unchanged during this update. Do not reset database or recreate admin.

```bash
cd /opt/metrotech-hrm-v1
git status --short
git fetch origin feature/hrm-v1-foundation
git merge --ff-only origin/feature/hrm-v1-foundation

# Backup the SQLite database before migration; do not commit the backup.
mkdir -p /opt/metrotech-hrm-v1-backups
cp -a database/database.sqlite "/opt/metrotech-hrm-v1-backups/hrm-before-masterdata-$(date +%Y%m%d-%H%M%S).sqlite"

docker compose -f compose.v1.yml build app
docker compose -f compose.v1.yml run --rm --no-deps app php artisan migrate --force
docker compose -f compose.v1.yml up -d --no-build app
docker compose -f compose.v1.yml ps
curl -I --max-time 15 http://127.0.0.1:18091/login
```

This is development only: the current publicly accessible HTTP server has **no TLS**; password and session transport are exposed. Do not use real HR data or reuse work account passwords until HTTPS and production serving are configured.


## Attendance foundation — backend only, no live punches

The attendance data model and pure policy validation are now being developed. They are deliberately **not connected to browser-facing routes** yet, and no Clock In/Out, camera upload or GPS evidence collection has been enabled.

- Migration: `2026_10_19_000005_create_attendance_records` creates session/punch tables, private evidence-path metadata and database uniqueness constraints.
- GPS policy: MS validates active assigned worksite, reported accuracy and Haversine distance; Mobile collects location evidence but imposes no specific geofence.
- Duration policy: Mobile requires **480 elapsed minutes including breaks**; early checkout must be saved with `insufficient_hours` after the punch handler is implemented.
- Clock In/Out must use authoritative server time, private evidence storage, per-employee authorization and an audit trail.
- Browser GPS and selfie are not spoof-proof. Testing against GPS manipulation and camera replay is pending.
- **Do not use the public HTTP POC to collect or send actual employee photos, locations, passwords reused elsewhere, or salary data.** Before enabling punch routes: HTTPS, private storage access controls, evidence retention and a production-appropriate web runtime are required.

No database migration is required on the VM until the next tested/deployable batch is announced.


## UI v2

The Metrotech blue-gradient redesign for HR/Executive dashboards, navigation, and management forms is implemented. See [UI v2 notes](docs/UI_V2.md). Displays real counts and metadata rather than dummy engagement/attendance figures.


## MVP outstanding checkpoint (Batch 1–3 only)

**Current source of truth:** [Outstanding MVP checkpoint](docs/OUTSTANDING_MVP_CHECKPOINT.md). Follow [Batch 1 — Employee Access](https://github.com/tsaeeeee/Metrotech-HRM/issues/1), [Batch 2 — Attendance, GPS and MapLibre](https://github.com/tsaeeeee/Metrotech-HRM/issues/2), and [Batch 3 — Weekly Timesheet/Owner Approval](https://github.com/tsaeeeee/Metrotech-HRM/issues/3) in order. OpenStreetMap data via MapLibre + OpenFreeMap (Positron) is the chosen map stack; no continuous employee tracking. Keep payroll and other extensions out of MVP.
