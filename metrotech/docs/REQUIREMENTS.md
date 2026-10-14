# Metrotech HRM: implementation baseline (2026-10-14)

## Scope accepted for initial POC
- Horilla HRMS 2.0 base (LGPL-2.1); simplified, role-oriented interface.
- Employee PWA: live selfie required for every Clock In **and** Clock Out, fresh GPS, server-side geofence validation.
- Work locations and employee-assigned zones; initial circular zones 100–150m, configurable by HR.
- Evidence: compressed & normalized image, in private storage, with integrity hash; no publicly addressable media.
- Retention proposal: 30 days **after final approval**, with dispute holds, audit and cleanup scheduling.
- Weekly timesheet summary for owner review; return individual incorrect events, not an entire approved week.
- Corrections are new linked revisions; preserve original events and reason/approval audit.
- Leave, work schedules and payroll reporting/payslips.
- Sender: Metrotech HRM <noreply@metrotech.id>, only after human-confirmed payment; no bank disbursement.
- PDF payslips must be encrypted AES-256 with high-entropy secrets provided out-of-band.
- Organization roles: owner/director also HR/Admin; team lead inputs scheduling; external consultant narrowly scoped; engineers self-service. Exact permissions are to be designed.

## Important security requirements
- Enforce capture evidence on **every** employee attendance write path including legacy web/API, or disable those paths.
- Browser camera and geolocation are not tamper-proof; never advertise a PWA as spoof-proof.
- Reject missing selfie/GPS and fail closed for policy errors; provide audited exception request path.
- Always validate on server: authenticated employee, active shift/location assignment, nonce, event type, GPS freshness/accuracy, distance/radius, image content and size.
- Avoid exposing unused Horilla modules only via CSS; protect backend permissions/routes too.
- Enforce salary-document access control on every API, export and email endpoint.
- Never send payroll data until bank payment was independently confirmed.
- Email acceptance by SMTP does **not** equal inbox delivery.
- Protect logs/backups and monitor image file access; keep retention consistent across copies/backups.

## Source review findings
Upstream: https://github.com/horilla/horilla-hr, stable branch 2.0. Snapshot pinned for import at `b947b0813936e7f1dcb16c63ff65326e45c9f709`.
- `attendance/views/clock_in_out.py` and `horilla_api/api_views/attendance/views.py`: separate punch entry points.
- `attendance/methods/utils.py`: web geofence check exists in current version, but selfie evidence enforcement needs Metrotech implementation.
- `geofencing/models.py`: a radius mapped to Company. Assigned site zones need separate extension.
- `payroll/threadings/mail.py`: generates ordinary PDF and can use the acting employee as sender.
- `horilla_api/api_views/payroll/views.py`: payslip send/download API routes must be guarded.
- `docker-compose.yml`: development credentials and exposed port are unsafe on a shared/public VM unless overridden.
- `docker-compose.prod.yml`: upstream compose syntax needs Compose >= 2.24.

## Delivery phases
1. Import pinned Horilla source, git history/document source SHA, isolated container smoke test.
2. New Metrotech HRM admin shell/navigation and role-based display/security.
3. Selfie + GPS PWA, server-side required evidence, protected media and per-location geofence.
4. Weekly timesheet review, event correction workflow and audited retention cleanup.
5. Leave integration, payroll/payslip output, encrypted attachment + mail queue, dry-run with dummy values.
6. Review permissions, mobile testing, no data loss on rebuild/recreate, backup/restore and security tests.
