# Metrotech HRM — Phase 1 Security & Functional Acceptance

## Scope
- Custom, flat, navy-blue Django presentation layer at /metrotech/; original Horilla models and database remain in place.
- Feature flag METROTECH_UI_ENABLED, off by default; development Compose overlay sets on.
- Original Horilla home goes to Metrotech shell only when enabled. Login and initialization wizard remain Horilla.
- Privileged Employees directory: read-only; only superuser or employee.view_employee; non-superusers additionally restricted to their own company; if company association is missing, show no records.
- Attendance: only the current signed-in employee's last 10 clock records. **No clock in/out writes**.
- Leave: only the current signed-in employee's last 10 requests. **No requests or approval actions**.
- Schedules, Payroll, Reports and Settings: navigation landing pages only; **no confidential data fetched, no pay-slip route exposed**.
- Reports: superuser or attendance.view_attendance; Settings: superuser only.
- Logout uses POST + CSRF protection, instead of legacy GET logout.
- All Metrotech section URLs enforce permissions on direct requests, not only navigation display.
- All Metrotech pages are GET-only, cache-controlled private/no-store, no iframe embedding.
- No untrusted HTML rendering or third-party front-end script imports.

## Explicitly not in Phase 1 (blockers to real-data rollout)
- Legacy Horilla pages and API routes still exist. Hiding them in new navigation does NOT secure them.
- Mandatory selfie+GPS / geofence attendance with all web and API write paths protected.
- Dedicated weekly attendance approval/correction audit.
- Strong company isolation and comprehensive role permissions across *legacy* Horilla backend endpoints.
- Secure payslip download/email encryption, payment confirmation, and delivery evidence.
- General penetration/security review, CSRF/secure-cookie and HTTPS mobile PWA testing.
- End-to-end browser smoke testing against this image and VM (must be completed after image build).

## Build/release gates
1. Syntax check new Python.
2. Test navigation: anonymous/inactive fail closed, employee cannot see admin sections, superuser can.
3. Run Django UI regressions inside built image before GHCR publish.
4. Deployment manually and only to isolated dev stack; no shared/production data.
5. After deploy test 200 login, 302 authenticated home, 200 permitted sections, 403 forbidden direct URLs, 405 unsafe HTTP methods, CSRF on POST logout, mobile rendering, no salary data leakage.
6. Verify DB/Redis and web health and RAM; scheduler remains stopped.

## Rollback
- Disable METROTECH_UI_ENABLED in the dev Compose overlay or roll back to previous tagged image. Root homepage uses Horilla fallback when flag is disabled.
- Preserve named database/media volumes. Never use docker compose down -v on shared dev host.
