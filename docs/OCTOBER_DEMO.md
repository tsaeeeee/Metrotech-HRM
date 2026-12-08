# October 2026 presentation reset

> Historical implementation notes. Weekly Timesheets are retired as of the 8 December 2026 update. Use [HRM flow and setup](HRM_FLOW_AND_SETUP.md) for current menus and approvals.


Run `bash deploy/demo-reset.sh --execute` from the HRM repository on
`feature/hrm-v1-foundation`. This is a destructive, repeatable demo reset, not an
incremental import. It builds the new image first, previews affected records,
stops the payroll worker and HTTP service, backs up SQLite, archives attendance
evidence, then resets and seeds in one database transaction. A failed seed rolls
back old records and restores archived evidence. On script failure, resolve the
error before restarting the app/worker; the script does not automatically retry.

All existing `hr_admin` users are preserved, including IDs, email, active status,
password hashes and other account fields. Remember-me tokens and all sessions are
cleared, so sign in again. All other users, employees, business records, queued
notifications and framework cache data are removed. Migrations, schema, application
configuration, APP_KEY and existing backup folders are retained. IDs are not recycled.
Unknown tables or no active HR/Admin stop the operation before any deletion.

Private backups live under `storage/backups/demo-reset-<timestamp>-<random>/`:

- `database.sqlite`: verified snapshot of all original data.
- `attendance/`: original attendance images, including orphaned images.
- `manifest.json`: reset scope and preserved administrator IDs.
- `demo-access.txt`: logins and the newly generated demo password (mode 0600).

Keep the current APP_KEY when restoring a backup: payroll payloads are encrypted.
Do not import this scenario into a different database or copy it to other Metrotech
applications. No `.env` edits or database migrations are introduced by this change.

## Accounts

A new random password is generated on each reset and printed only after success.
It is shared by the six new demo accounts for convenient role switching. Existing
administrator passwords are never changed. Do not share the credential output in
presentation screenshots or chat logs.

| Login | Role | Employee ID | Purpose |
| --- | --- | --- | --- |
| Existing Admin login | HR/Admin | unchanged | Submit payroll, review, payment confirmation and email |
| executive@hrm-demo.invalid | Executive | none | Final approvals; no personal employee/timesheet profile |
| lead@hrm-demo.invalid | Team Lead | none | Review both demonstration teams |
| tsabit@metrotech.id | Employee | 20260025 | Muhammad Tsabit Imanadi; full payroll flow from Draft |
| ardi@hrm-demo.invalid | Employee | DEMO-002 | Payroll awaiting Executive approval |
| maya@hrm-demo.invalid | Employee | DEMO-003 | Approved payroll awaiting HR payment confirmation |
| raka@hrm-demo.invalid | Employee | DEMO-004 | Paid payroll with a downloadable protected PDF |

Only Tsabit's email is a real delivery address. Other addresses deliberately use
`.invalid`. The seed sends no email and queues no notification. For an actual email
demonstration, send Tsabit's individual payslip after completing approval/payment;
do not blast the fictitious addresses. Ordinary notification settings resume after
the command ends.

## Dataset

- October **2026**, not an automatically changing previous month.
- One demo department/position, two teams (MS and Mobile), one labelled synthetic
  Jakarta worksite, one 08:00–16:00 shift, and four employee profiles.
- 88 weekday shifts; weekends are OFF. 83 attendance sessions and 166 punches;
  five dates are reserved for pending/approved leave without attendance conflicts.
- GPS and evidence are synthetic. The JPEG explicitly says DEMO and is not a real
  face capture. Geofencing and attendance validation in normal use are unchanged.
- Each employee has a 2026 annual leave allowance of 12 days and a 2024 employment
  start date. These are demo settings, not payroll or legal calculations.
- Weeks starting 5 and 12 October are approved for all employees. The week starting
  19 October contains the live review scenarios below. The last week remains open
  for normal submission; the seeder never bypasses the week-completion rule.
- Payroll uses English line items marked DEMO, with net pay of IDR 9,000,000,
  9,250,000, 9,500,000 and 9,750,000. No bank transfer occurs.

## Presentation sequence

1. Sign in as HR/Admin and open My Tasks. Open Tsabit's October payroll (Draft),
   review its components and submit it to Executive.
2. Sign in as Executive. Open My Tasks / Task Review, approve Tsabit's payroll,
   then show that the task has moved to HR/Admin.
3. In HR/Admin, confirm payment **for this dummy record only**, using a `DEMO-`
   payment reference. Download the PDF or send the individual payslip to Tsabit.
   The email contains its PDF password under Reference.
4. As Tsabit, open My Tasks: explain the 21 October early departure (six actual
   hours), then submit the week for review. Team Lead reviews with a note and sends
   it to Executive for approval. Actual clock-in/out punches remain unchanged.
5. Ardi already has a seven-hour explanation for 22 October; Team Lead can review
   it with a note. Maya's week awaits team review; Raka's week awaits Executive.
6. Leave examples: Tsabit's annual leave on 26 October awaits review; Ardi's
   marriage leave on 26–28 October awaits Executive; Maya's annual leave on
   28 October is approved; Raka has a rejected permission request in History.
7. Set attendance/payroll/report filters to October 2026 when browsing historical
   data. My Tasks counts all periods automatically.

The scenario is valid from 31 October 2026 through 24 January 2027, within the
application's existing backdated-leave window. Later execution stops before reset.
