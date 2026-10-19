# Metrotech HRM v1 — Shift Scheduling Batch

**Status:** Implemented for the HR/Admin development POC. Clock In/Out, GPS validation, Timesheets, Leave and Payslip are NOT live.

## Workflow
1. HR creates Departments, Positions, Employees, Teams and Worksites as needed.
2. HR creates **Shift Templates** (code, name, start/end time, enabled status), e.g. 09:00–17:00, 22:00–06:00. Durations must be 60–1439 minutes; end earlier than start means next day.
3. HR assigns a shift to an active Employee with an active MS/Mobile team, selecting a work date and template.
4. **MS Team:** requires an active Worksite. The scheduled local start/end uses the Worksite's timezone (WIB/WITA/WIT). Both punches will later require GPS geofence at that assigned site.
5. **Mobile Team:** worksite must be empty, template must plan at least 480 minutes **including breaks**. The scheduled timezone is Asia/Jakarta (WIB); its actual attendance minimum will also be 480 elapsed minutes (not yet implemented).
6. Weekly Roster lists dates, people, policy snapshot, worksite, local time, and status. Executive has read-only visibility; HR/Admin may create, update and cancel.
7. Cancellation is confirmed on a separate screen; the record is retained with status Cancelled and actor/timestamp audit. HR may edit the cancelled assignment to restore it when appropriate.

## Schema
- \`shift_templates\`: code, name, start/end HH:MM, minutes, is_active. Once used by ANY assignment, the hours cannot be changed.
- \`shift_assignments\`: employee, team, shift_template, optional worksite, **logical work_date**, timezone, policy snapshot, UTC start/end instants, status, creator, cancellation details.
- \`master_audit_logs\`: captures before/after changes. Original assignments are not deleted by the UI.

## Important validation and boundaries
- One assignment record per employee and work date, including a cancelled record, enforced by UNIQUE constraint. To restore, **edit cancelled record**, do not create duplicate.
- Overlapping scheduled windows across adjacent dates are rejected, including 22:00–06:00 overlapping 05:00–13:00.
- Invalid/inactive teams, worksite or templates are rejected.
- Reassignment to a different employee or date requires a different record, keeping the original slot auditable.
- Past work dates cannot be scheduled from this screen, and past assignments cannot be cancelled.
- Team Lead and Employee cannot access company-wide roster yet; their scoped schedule views will be added only after employee login provisioning and team lead mapping exist.
- All date arithmetic uses the worksite's explicit IANA timezone for MS, or WIB for Mobile. Actual UTC timestamps are stored as snapshots so later worksite/template changes do not silently alter history.

## Not implemented / deployment limitations
- No Clock In/Out endpoint, selfie storage, GPS geofencing enforcement, or timesheet calculations in this batch. Scheduling is not proof of attendance.
- No recurring/automatic roster generation or holidays/leave/overtime rules yet. HR creates shifts individually for now.
- No live team lead assignment permissions. Executive can view a global roster; HR can edit.
- No real employee profiles or worksite data on the public HTTP proof-of-concept. Upgrade to secure HTTPS and production PHP server before actual operation.
- Database-level same-work-date uniqueness is guaranteed. Cross-day overlap validation is application-level for now and still requires production concurrency tests.
