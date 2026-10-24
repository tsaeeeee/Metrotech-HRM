# Metrotech HRM v1 — Product Specification

**Status:** approved workflow baseline; implementation pending. Updated 2026-10-19.

## Product goal
A lightweight, mobile-friendly HR platform with employee, worksite, attendance, scheduling, weekly timesheet, leave, and eventually payslip modules. Use an independently written codebase; Attendly is a **functional reference only**, not a code dependency.

## Organization and access
- Structure: **Department → Position → Employee**.
- Team and role are separate attributes. Teams initially: **MS Team**, **Mobile Team**.
- **Executive Corporate** is a department, never an automatic privilege grant.
- **Executive**: executive dashboard, company-wide activity/analytics, assigned approval privileges; payroll details require separate explicit permission.
- **HR/Admin**: employees, departments, positions, worksite registry, scheduling, timesheet review, leave, payslip/payroll preparation.
- **Team Lead**: shift planning and attendance review scoped to their assigned team.
- **Employee**: own attendance, work schedule, requests, history, payslips only.
- All API/controller permissions are checked server-side. Deny by default. Log permission/role changes.

## Worksite vs branch
Replace business-language `Branch` with `Worksite`: a GPS clock-in/out location (office, warehouse, customer location, data center, or temporary worksite). An employee may work at different worksites across assignments. Worksites carry name, GPS coordinates, adjustable geofence radius (initial target 100–150m), allowable GPS accuracy, timezone, active state.

## MS Team policy
- Must have an active shift assignment identifying date, shift template and permitted worksite.
- Server must validate fresh selfie, GPS accuracy and assigned-worksite radius **for both Clock In and Clock Out**.
- Work schedule follows shift template (including night shift and overtime policy, to be determined).
- A missing or inactive site assignment never silently downgrades to unrestricted attendance.
- Rejected attempts are audited. HR/Owner correction flow is separate and preserves original evidence.

## Mobile Team policy — CONFIRMED
- Worksite is *not* a geofence restriction. Clock In and Clock Out may occur at different locations.
- Fresh selfie and GPS are still required for both punches.
- Minimum **8 elapsed hours** between server-recorded Clock In and Clock Out, **including breaks**. No lunch subtraction.
- Example: 09:00–17:00 → valid 8h. 09:00–16:30 → `insufficient_hours` 7h30.
- An early Clock Out is saved (not blocked), flagged for timesheet review.
- Overnight sessions must work (e.g., 22:00–06:00) and preserve a logical work date.

## Attendance validation
1. Authenticated employee loads assigned team policy, shift and (for MS) worksite.
2. Browser captures camera selfie and geolocation; server receives media/location plus request context.
3. Server rejects missing/invalid inputs, disallowed location for MS, duplicate punches, and inactive users; records rejects in an audit trail.
4. Server timestamp is authoritative, stored in UTC; display according to explicit IANA timezone (default Asia/Jakarta).
5. Accepted Clock In/Out persist a single attendance session even across midnight.
6. Error messages are user-friendly and must not leak stack traces.
7. Device GPS and camera inputs can be spoofed; browser checks, Haversine and GPS-sample heuristics are **not proof of liveness or authenticity**. Threat model and tests required.

## Weekly timesheets
- Derived from actual attendance sessions, shift/worksite assignments and exception statuses.
- Draft → HR Reviewed → Executive/Owner Approved → Finalized. Team Leads can review own team if delegated.
- HR/approvers may return specific dates for correction; corrections are append-only audit records, never overwrite original punches without history.
- Approved records are stable and versioned. Policy for holidays, leave and overtime remains configurable.

## Future modules
- Leave request and entitlement workflow with approval permissions.
- Payroll **reporting + manually entered components** at first; independent `payroll.view`, `payroll.approve` and `payslip.send` permissions.
- Password-protected PDF payslips emailed from approved SMTP only after payment has been manually confirmed; **no automatic bank transfer**.
- PWA with HTTPS, proper app manifest and installable Employee experience; online-only punches.

## Pending acceptance decisions
- MS shift templates, worksite assignment override/temporary visit rules.
- Calendar cutoffs for weekly timesheets; leave/holiday interactions; missed punch escalation.
- Who can approve a timesheet and access detailed payroll for Executive Corporate.
- Employee retention/consent policy for photos and coordinates; statutory requirements for payroll retention.


## Payroll access decision — 2026-10-24

For the initial small-office rollout, all active Executive accounts explicitly receive Payroll view/approve access. HR prepares/confirms payment/sends slips. Employees and team leads see only their own paid slips. This decision supersedes the pending separate Executive payroll-permission requirement above. Batch 5 implements manually entered monthly components; see `BATCH5_PAYROLL.md`.
