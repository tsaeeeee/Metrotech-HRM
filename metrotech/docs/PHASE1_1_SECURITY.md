# Metrotech HRM Phase 1.1 — Legacy Route Lockdown

This phase adds a **fail-closed preview boundary** around the Horilla backend.
The original backend remains installed, with data/migrations untouched.

## Activation (isolated dev only)

- Environment `METROTECH_UI_ENABLED=1` displays Metrotech shell.
- Environment `METROTECH_LEGACY_LOCKDOWN=1` returns HTTP 403 for all legacy Horilla routes.
- Both are set by `metrotech/deploy/compose.pull.yml` on dev. Production defaults remain disabled.
- Explicitly allowed paths: `/` (GET/HEAD redirect), `/login/` (GET/HEAD/POST),
  `/health/`, `/ready/` (GET/HEAD), `/static/*` (GET/HEAD), and `/metrotech/*`.
  All other legacy paths (including attendance punch, payroll export/email,
  user reset flows, historical APIs and Django admin) are blocked in this mode.
- The Metrotech shell still independently checks authentication/roles/per-page permissions.
  Blocking legacy does **not** make prototype HR/payroll modules ready for real data.

## Caveats

- This is a temporary high-security preview shell, not an endpoint-by-endpoint
  review. Enable additional legacy endpoints only after tests verify their
  specific permissions, company scoping, CSRF, and PII handling.
- Media delivery is blocked through Django paths, but Nginx must independently
  deny direct `/media/` alias/static paths. Inspect reverse proxy separately.
- Forgot password, stock Horilla settings, Django admin and onboarding wizards
  are **intentionally inaccessible** while guard is enabled. Dev superuser password
  reset can be done from CLI. No real data on this environment yet.
- Deployment should run this on the `metrotech-dev` branch with a rollback
  image pinned by SHA, not an unversioned image.
- Rollback: set `METROTECH_LEGACY_LOCKDOWN=0` or revert to previous image,
  and recreate only web. Do not delete PostgreSQL or media volumes.

## Test expectations
- Anonymous `/metrotech/` redirects to login (browser).
- Owner is denied `/dashboard/` / `/payroll/` (HTTP 403) in lockdown mode.
- Owner `/metrotech/` remains operational.
- Employee is denied `/metrotech/employees/`, reports, settings (HTTP 403).
- `/metrotech/attendance/` is read-only; no Clock In allowed until selfie/GPS enforcement exists.
- Existing HRM HTTPS and health checks remain functional.

## Employee Management foundation
- HR-authorized users can search and view an employee profile, scoped to their
  own assigned company. Owner/superuser can view the company-wide directory.
- The detail page reads **explicitly whitelisted** employee/profile fields
  (name, badge, worksite, department, job role, active status), not salary,
  bank, contact details, or other sensitive personnel data.
- No add/edit/deactivate actions are enabled. This avoids creating orphan
  Horilla accounts before provisioning / permission / audit rules are tested.
