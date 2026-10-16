# Metrotech HRM — Shift Management + Weekly Timesheet Batch

## Functional changes
- Schedules page shows the signed-in employee's assigned recurring weekly shift.
- Owner/System Admin can create and edit Horilla shift master records through
  `/metrotech/schedules/new/` and `/metrotech/schedules/<id>/edit/`.
- Editor captures name, one or more companies, selected weekdays,
  start/end times and minimum working hours. Automatically marks night shifts
  when end time comes before start time.
- All weekday and schedule links are written to the existing Horilla models in
  a transaction, including their company relationships.
- Existing weekdays cannot be removed; changes to shifts with historical
  attendance and edits of complex per-day shift policies are rejected. Create
  a new shift for such policy changes; don't rewrite old attendance history.
- Employee Add/Edit now includes optional **Assigned Shift** with server-side
  company membership validation. Non-owner HR users cannot assign a shift from
  an unrelated company. Disabled employee credentials remain untouched.
- Timesheets page `/metrotech/timesheets/` has Mon-Sun selection, read-only
  completed-hours totals, distinct worked days, and missing/invalid punch flags.
- Employee sees their own records. Owner sees the first 100 employees; a
  company-scoped HR user sees the team only with BOTH
  `employee.view_employee` and `attendance.view_attendanceactivity`; other
  users see only their own data.
- Calculation prioritizes full Horilla UTC-aware in/out datetimes, supports
  sessions past midnight and excludes invalid or incomplete intervals.
- At most 5,000 activity rows per selected week to avoid load spikes on
  the shared 2 GB dev VM; a visible limit warning appears when capped.

## What is deliberately NOT enabled
- No official clock-in/out, selfie storage, geofence authorization to punch,
  timesheet approval mutation, salary export, or payroll synchronization.
- No new database models or migrations, and no deletion of shift records.
- No UI styling overhaul; functional testing comes first.
- Existing company and employee security routes remain locked.
- This is a dev preview: use dummy company/shift/employee records only.

## Deploy once, after GitHub Actions green
1. Wait for the green build matching the latest HEAD commit under
   `https://github.com/tsaeeeee/Metrotech-HRM/actions/workflows/build-hrm-dev.yml`.
2. Run on VM:
   `cd /opt/metrotech-hrm && git pull --ff-only origin metrotech-dev && bash metrotech/deploy/upgrade-dev.sh`
3. The script waits for a late GHCR image (maximum ~8 minutes), preserves
   its previous web image, backs up the HRM DB, recreates ONLY HRM web, then
   checks health/HTTPS. Never rebuild the 1.57GB Horilla image on the VM.

## Batch smoke test
1. Owner -> Schedules -> Add Shift: create `QA Day Shift`, company
   PT Metro Tech Indonesia, Mon–Fri, 09:00–17:00, minimum 08:00.
2. Edit this dummy shift to `QA Day Shift v2`; refresh, verify persisted.
3. Edit Employee ID 3 and select the dummy assigned shift, save, verify
   Schedules shows your own shift only when user is linked to that employee.
4. Create a dummy Night Shift 22:00–06:00, minimum 08:00; verify the
   weekday schedule, and never punch with it yet.
5. Non-owner cannot load `/metrotech/schedules/new/` or the edit URL.
6. Try to assign a shift from company A to an employee in company B;
   validation must reject the mismatch.
7. Timesheets shows current Mon–Sun week. Prev/Next selects adjacent week.
8. Missing clock-out must be flagged; hours derived ONLY from complete
   Horilla attendance activity pairs, not arbitrary clock-time subtraction.
9. HR without view_attendanceactivity must not see company-wide timesheets;
   HR with both permissions must see only their assigned company.
10. HRM health 200; legacy `/payroll/` and `/attendance/` remain 403;
    WMS, monitoring, Akamai Alarm containers remain untouched.

## To enable punch writes in a later batch
Audit Horilla's shift day/overtime/attendance saves, design encrypted private
selfie storage (retention and authorized access), support location rules for
field engineers/remote sites, implement replay-resistant server timestamps,
transactional checks and isolation, then add explicit timesheet review.
