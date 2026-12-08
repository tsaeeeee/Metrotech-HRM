# Pending tasks

> Historical implementation notes. Weekly Timesheets are retired as of the 8 December 2026 update. Use [HRM flow and setup](HRM_FLOW_AND_SETUP.md) for current menus and approvals.


Each dashboard contains one My Tasks card. Its count matches the Task Review badge
in desktop and mobile navigation. Employees use My Tasks instead of the review inbox.
Counts refresh on each page request and are independent of month and list filters.

| Role | Included work |
| --- | --- |
| Executive | Reviewed leave, weekly timesheets awaiting final approval, submitted payroll; own records and own payroll submissions are excluded. |
| HR/Admin | Existing leave/timesheet review queue, payroll drafts, approved payroll awaiting payment confirmation, paid payslips ready to send or needing delivery reconciliation. |
| Team Lead | Existing review queue for managed teams; own records are excluded from review. |
| Employee / Team Lead / HR with an employee profile | Own returned or reopened timesheets requiring correction or resubmission. |

Pending tasks link straight to the corresponding record. Payroll is included in the
Task Review list, including records outside the current month. Salary amounts, PDF
passwords and encrypted payroll payloads are not loaded by the task queries.

Queued emails, current sending attempts and sent emails are excluded. A sending
attempt older than five minutes appears as Check email delivery for manual review;
opening a task never retries or sends email. Uncertain deliveries also require review.
Existing workflow permissions, approval history and email notification rules remain
unchanged. Unsubmitted weeks without a weekly-timesheet record are not generated as
tasks; they remain available in Timesheets. Pending employee requests awaiting someone
else's approval are not counted as personal actions.

## Acceptance checks

1. Submit a next-month payroll. Executive sees one approval task even while viewing
   the current month's dashboard. HR sees no payment task until approval.
2. Approve it. Reload both dashboards: Executive loses the task; HR sees Confirm payment.
3. Confirm payment, then send the payslip. HR sees Send payslip before queueing; the
   task disappears when queued/sent and returns if manual delivery review is needed.
4. A lead sees only their team's review tasks. Employees see only their own returned
   or reopened weeks. Executives do not receive personal timesheet tasks.
5. Dashboard totals and navigation badges agree, including after opening a filtered
   or paginated inbox. Zero pending tasks shows a clear empty card and no badge.
