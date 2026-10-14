# Metrotech HRM

Internal HR Management POC for Metrotech, based on [Horilla HRMS](https://github.com/horilla/horilla-hr) 2.0.

> **Project status:** development scaffold; do not use for real attendance, live payroll, or real employee evidence until security and workflow acceptance tests pass.

Development is kept on `metrotech-dev`. The `main` branch is intentionally kept as a safe landing page while the Horilla source is collected and customized on the development VM.

## Planned modules
- Employee HR dashboard: simple role-oriented UI
- Clock In/Out PWA: mandatory live selfie + GPS, assigned 100–150m zones
- Weekly timesheet approval by owner; event-level corrections and audit
- Private compressed evidence, configurable 30-day post-approval retention with holds
- Leave requests and shift schedules
- Payroll reports and password-protected PDF payslips
- SMTP: Metrotech HRM <noreply@metrotech.id>, only after manually verified payment
- No bank disbursement for v1

## Development
See [metrotech/README.md](metrotech/README.md) on the `metrotech-dev` branch for the source import, isolation, and test procedures.

## Open source
The intended Horilla upstream is LGPL-2.1 licensed. On source import, preserve Horilla's license, notices and attribution; review any separate dependencies' licenses. This repo is private to limit access to HR code and configuration, **not** a place for employee data, salary exports, secrets, PDFs, or photos.
