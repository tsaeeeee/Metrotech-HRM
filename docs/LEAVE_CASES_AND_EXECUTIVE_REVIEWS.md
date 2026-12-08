# Leave cases and executive reviews

> Historical implementation notes. Weekly Timesheets are retired as of the 8 December 2026 update. Use [HRM flow and setup](HRM_FLOW_AND_SETUP.md) for current menus and approvals.


Implemented 23 October 2026. Additive follow-up to batches 3–4. The next module is named **Payroll**; it is not part of this deployment.

## Leave

The Leave Policy modal has a stationary title/close button, an independently scrolling list and sticky table column headings. Request Leave and Set Allowance both select the leave type. The balance table can switch types.

Annual leave retains the existing employment-date, annual period, working roster, pending reservation and carryover rules. Other types use an employee + leave type + event/case date balance. Reuse the same event date for split requests. The reviewer verifies that the event is real and the same event has not been re-entered under a different date; the system cannot independently verify a marriage, birth or medical event.

- Marriage: 3 roster working days; child marriage/circumcision/baptism: 2; specified immediate-family bereavement: 2; household-family bereavement: 1; wife's childbirth/miscarriage: base 2. HR can configure better company benefits / the applicable additional childbirth accompaniment through Set Allowance with a reason.
- Menstrual leave: first and second calendar days of the cycle when pain prevents work, notified to the employer. The first day is the event date.
- Maternity: a minimum entitlement covering 3 calendar months, with exact calendar dates rather than a universal 90 days. Requests may use portions of that allowance. HR configures an extended period with the applicable doctor reference; the form derives its calendar day count. The statutory special-condition extension is up to the following 3 months; more generous company terms require HR confirmation.
- Miscarriage: doctor/midwife recommendation reference; 1.5 months or the medically recommended duration is checked by the reviewer. The app does not silently replace calendar months with a universal 45-day cap.
- Sick, religious obligation, state duty, permission and unpaid leave: no invented annual quota. Until a duration is confirmed, the case shows **Awaiting duration**. Employee may submit; review confirms the requested duration for that case, or HR sets/extends it explicitly. Further requests for that same case cannot exceed the confirmed balance. A medical continuation is an extension of the same case, not a fictional fresh statutory quota.

For short paid event leave, charging follows scheduled work dates, with explicit OFF/ONCALL days excluded. These implementation terms should match the employment agreement/company regulation/collective agreement. Calendar-based leave includes all dates. Used + pending reservations are checked at submission, review and final approval, under the shared employee lock. Cancellation/rejection releases recorded reservations. Allowance changes are audited/versioned and cannot reduce statutory defaults or already used/reserved days. Legacy requests without new snapshots are conservatively counted by calendar days until reviewed again; HR must reconcile these against the actual records.

References: [UU 13/2003 Articles 81–82, 93](https://jdih.kemnaker.go.id/asset/data_puu/peraturan_file_13.pdf), [UU 6/2023 Article 79](https://jdih.kemnaker.go.id/asset/data_puu/2023UU06_Naker.pdf), [UU 4/2024 Articles 4–6](https://peraturan.bpk.go.id/Download/349268/UU%20Nomor%204%20Tahun%202024.pdf). Statutory reference rights are not caps on better company terms. Payroll/pay-rate calculation remains separate.

## Employee → Team Lead / HR → Executive

Employees have Request Leave in their own menu and dashboard. They can submit only their linked profile; HR can submit on behalf. Leave goes pending → reviewed by TL/HR → approved/rejected by Executive. Self-review/approval remains denied.

Closed Monday–Sunday timesheets now support employee **Submit week for review** (`submitted`). Submitted weeks freeze source edits until returned. TL/HR reviews the employee's team and sends a reviewed snapshot to Executive (`pending`). Executive approves or returns selected dates with a reason. Existing TL/HR submission of a clean completed week remains available.

Employee **Request an attendance change** works for any scheduled date in an editable completed week, including a valid attendance record. A reason is mandatory; corrected local date/times are optional and must be supplied as a valid pair. The original attendance, GPS, selfie and timestamps remain unchanged. Return cycles are preserved across employee resubmission so explanations are not lost. Review notes are mandatory when accepting corrections. Reason-only exceptions keep actual recorded hours rather than fabricating a full shift. Pending/approved weeks require return/reopen before new changes; approved reopening is Executive-only with a reason.

Executive has **Approvals** in the sidebar and a dashboard pending count. HR/TL have **Reviews**. The inbox combines leave and weekly timesheets, with an attendance-change filter and decision history. Each item opens its detailed evidence, proposal/reason and audit trail before decision. Scope, self-review guards, stale version/source/correction checks and overnight week-close rules still apply.

## Deployment and UAT

Pull `feature/hrm-v1-foundation`, then `bash deploy/batch34.sh`. Migration `2026_10_23_000011_add_leave_cases_and_review_submissions` adds case allowances, leave date snapshots and timesheet correction-cycle tracking. No employee/attendance/request records are reset.

1. Open Leave Policy on desktop/PWA and scroll to the bottom: title/close and table headings stay visible.
2. As employee, request 2 marriage working days; a second request for the same event has 1 day left. Try exceeding it. Check an OFF day, rejection/withdrawal and used/pending balances.
3. As HR, switch types in Set Allowance and edit the correct employee/event. Confirm period/medical references where relevant. Test an invalid save and reopen with old input.
4. Employee submits a completed week. TL reviews; Executive sees it only after TL/HR review and approves from the detail page. Check that an unrelated TL cannot access it.
5. Employee requests a change on a valid/short-hour record. Check mandatory reason, optional corrected time pair, return/resubmit and stale actions. Compare original and reviewed hours/evidence. Reason-only acceptance must retain actual hours.
6. Review inbox history and dashboard counts under HR, TL, Executive and employee accounts. Payroll remains the next batch.

Automated validation runs in GitHub CI (PHP/Laravel and isolated Docker build). Live desktop/PWA acceptance is performed after deployment on the VM.
