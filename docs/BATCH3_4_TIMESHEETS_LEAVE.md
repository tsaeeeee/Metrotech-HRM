# Batch 3 + 4 — Weekly timesheets, leave and scheduling

> Historical implementation notes. Weekly Timesheets are retired as of the 8 December 2026 update. Use [HRM flow and setup](HRM_FLOW_AND_SETUP.md) for current menus and approvals.


Implementation: 22 October 2026. Batch 5 (payroll, payslips, bank transfers) remains deferred.

## Delivered behavior

- Monday–Sunday timesheets grouped by employee and historical team. Logical shift work dates keep overnight work in the correct week. Each row shows its own timezone.
- Current weeks are previewable. Review opens only after the week ends AND the last shift's four-hour clock-out window closes.
- Team Leads review mapped teams; HR reviews across teams. Executive makes the final decision. Users cannot review or decide their own records.
- Missing attendance, missing clock out, insufficient hours and recorded GPS flags require an explanation/correction before submission. A reviewer may accept a documented exception with the recorded hours; it does not fabricate worked time.
- Reviewers return selected shift dates. Employees or HR submit explanations and optional corrected local date/times. Corrected hours are separate from recorded hours; original punches, photos, coordinates and timestamps are never rewritten by this workflow. Photo retention remains the existing 30-day policy.
- Each correction is a new revision. Submissions and decisions record actor, reason, timestamp, revision and a weekly snapshot. Executive can reopen approved weeks only with a reason. Stale source, stale decision and stale correction forms are rejected.
- Leave types: annual, sick, permission, unpaid. Counts are explicitly **calendar days**, not deducted entitlement. No assumed quota, accrual, public-holiday calendar or payroll calculation.
- Employees request leave; HR may submit on behalf. Team Lead/HR review → Executive approval. Rejection and withdrawal require a reason. Overlapping active requests are blocked.
- Approved leave cancels affected scheduled shifts without deleting them. Original roster details and day marks are retained. The planner shows linked LEAVE cells; My Schedule and Team Schedule show approved leave; timesheets show leave with zero worked hours.
- Approved dates cannot be overwritten by a direct shift edit, planner OFF/ONCALL/CLEAR, bulk edit, or attendance punch. Frozen timesheet weeks also block source changes.
- HR/Executive can cancel approved leave **before the first leave date**, with a reason. Only shifts cancelled by that leave are restored, with conflict checks. Existing OFF/ONCALL marks were never overwritten.
- Approval refuses dates with existing attendance or a conflicting team transfer. Original attendance exceptions must be handled through the weekly correction flow. Cancel/recreate an unapproved request after a team transfer. Approved leave restoration requires HR to reconcile the team mapping first.
- Leave ranges are limited to 90 calendar days; retrospective requests start at most 90 days ago. Roster leave coverage uses the shift's logical work date, including overnight shifts.

## Data and access

Additive migration `2026_10_22_000009_create_weekly_reviews_and_leave.php` creates four tables: weekly_timesheets, timesheet_corrections, leave_requests, workflow_events. No old records are deleted, reseeded or reset. Actor and parent records use restricted foreign keys. All mutations run in transactions and share employee locks; version checks reject repeated/outdated actions.

New routes require an active authenticated account. Server-side scope checks apply to detail pages and mutations, including cross-team IDs. Existing private evidence authorization is reused. No emails, external messages or new background jobs are sent.

## Deployment

From the VM checkout, pull the feature branch then run `bash deploy/batch34.sh`. It enters maintenance, creates a consistent SQLite backup under the mounted storage/backups directory, rebuilds only the app, runs additive migrations, compiles views and exits maintenance. A failure leaves maintenance enabled; inspect the error before retrying. Do not use migrate:fresh, reset, truncate or seed.

The backup contains attendance and employee information; it is outside the public directory. Existing evidence files in storage are unchanged. Rollback should normally restore the previous app image/code while retaining the additive tables. Restoring a database backup discards later activity and must be an explicit recovery decision, never an automatic deploy step.

## Validation and live acceptance

The full Laravel CI suite passed 109 tests after the inclusive SQLite date fix. Final access-hardening changes rerun the same suite. Automated feature tests cover approval and reopening, exact returned dates, original evidence immutability, overnight corrections and Sunday windows, stale source/revision forms, team scope/transfers, leave overlap, approval prerequisites, roster integration, all edit guards, attendance conflicts, cancellation restoration and range limits. Existing attendance/scheduling/access tests remain part of the full CI suite.

VM/browser/PWA UAT remains required after deployment; this checkpoint does not close the roadmap issues or claim live acceptance:

1. Employee requests leave; unrelated employee/Team Lead cannot open it. Assigned TL reviews; Executive approves. HR can request on behalf; self-review is denied.
2. Approved leave shows in planner and My Schedule, removes covered shifts from attendance capture, and rejects attempted planner overwrite. Cancel future leave as HR with a reason and verify the original roster returns.
3. Open a completed clean week as TL, submit, then approve as Executive. Try the same stale form again. Reopen only with a reason; verify Activity history.
4. Return one flagged date. Employee adds explanation/corrected times. Verify other dates and original selfie/GPS/punch times remain unchanged. TL reviews the proposal, Executive approves.
5. Check Sunday overnight shifts, missing punch/short-hour exceptions, transferred employees, mobile navigation and compact tables on desktop and PWA.

No local PHP/Docker/browser runtime was available in the editing environment. CI is the PHP and Docker validation source; live VM behavior is not claimed until UAT is run.
