# Metrotech HRM v1 — Delivery Plan

This is a **clean implementation track**, separate from the existing Attendly POC and archived Horilla branch. Do not deploy from this docs-only branch.

## Gate 0 — Ownership, environment and safety
- [x] Keep historic `metrotech-dev` (Horilla) untouched; create `feature/hrm-v1-foundation` from minimal main.
- [x] Agree team classification and Mobile eight-hour rule.
- [ ] Confirm full legal scope for any third-party code/assets before importing. Independently implement code from official Laravel skeleton.
- [ ] Confirm exact Metrotech master logo/favicon reference and styling.
- [ ] Backup existing Attendly POC DB/config and confirm rollback.
- [ ] Establish HTTPS for mobile testing; do not put real HR data in HTTP POC.
- [ ] Create separate dev directory/container/port; no global Docker cleanup.

## Milestone 1 — Independent Laravel foundation
- [ ] Bootstrap current supported Laravel from official starter, PHP runtime/containerized Composer and compiled CSS.
- [ ] Basic auth, rate limiting, session security, test accounts (no hardcoded credentials), baseline smoke tests.
- [ ] Design tokens, common form/select/button/table/modal, Metrotech logo/favicon.
- [ ] Employee/HR/Team Lead/Executive dashboard shells with server-side role policies.
- [ ] Readme for local dev, running tests, backup and rollback.
- **Acceptance**: secure login; role-restricted routes; common controls render correctly on phone+desktop; no placeholder copy; tests pass.

## Milestone 2 — Organization & worksites
- [ ] Departments → positions → employees; team membership and permission mapping.
- [ ] Worksites with coordinates/radius/accuracy; admin CRUD + audit log.
- [ ] Scoped Executive/HR/Team Lead/Employee views.
- **Acceptance**: users cannot inspect/mutate outside authorized scope; department changes never auto-grant Executive privileges.

## Milestone 3 — Shift scheduling & attendance
- [ ] Shift templates and assignments supporting overnight shifts.
- [ ] MS geofence both punches and active assigned worksite validation.
- [ ] Mobile GPS evidence only, mandatory selfie, min 480 elapsed minutes including break.
- [ ] Ensure early checkout saved and evaluated as insufficient, not refused.
- [ ] Private evidence, idempotency, timezones, audit events and exception handling.
- **Acceptance**: tests covering 09:00–17:00, 09:00–16:30, 22:00–06:00, out-of-radius MS, no assignment MS, different Mobile punch locations, duplicate submission, malicious user scopes.

## Milestone 4 — Weekly timesheets & leave
- [ ] HR review → Executive/Owner approval, return specific work date for correction, immutable history.
- [ ] Leave request workflow and scheduling interactions.
- **Acceptance**: only delegated approvers can approve; corrections retain original punches and review history.

## Milestone 5 — Payroll reports, payslip, PWA & hardening
- [ ] Explicit payroll permissions; monthly reports and encrypted PDFs; mail after payment confirmation only.
- [ ] PWA install, HTTPS camera/GPS mobile device tests, retention/privacy controls, DB/backup restore drill, resource/concurrency checks.
- **Acceptance**: no leakage of salary, selfie, GPS, debug errors, secrets; tested recovery and auditable permissions.

## Release discipline
- No source code from Attendly is copied; independent implementation and tests.
- Review each milestone before extending; no production push directly from feature branch.
- Every DB schema change uses an additive migration and backup.
- Every acceptance condition must be tested, not inferred from green Docker builds.
