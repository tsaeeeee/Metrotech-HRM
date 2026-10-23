# Leave allowances and compact workflow UI

Request Leave opens a native modal. Annual balances are separate from request history; type-specific guidance and event/reference fields appear in the form. The policy modal provides statutory reference amounts. Timesheets place NIK below the employee name. The shared navbar displays HRM instead of repeating each page title; the sidebar logo has no HRM label.

## Initial HR setup

1. In Employees, enter each person's actual continuous employment start date. Team membership dates are not used as employment dates. Existing profiles are deliberately left blank by the migration.
2. In Leave, use **Set allowance** for the employee. Set a full 12-month period matching the employment agreement/company regulation/collective agreement; entitlement defaults to 12 working days. Enter carryover only if company policy grants it. Enter prior usage outside recorded system requests. Do not count system usage twice.
3. If old annual requests lack recoverable roster data, reconcile those requests against the HR ledger and include them in opening usage, then check the reconciliation box. Recoverable legacy requests are automatically counted from their original shift backup (approved) or current roster (pending). Inspect the balance before enabling live requests.
4. Select **As of** to inspect another period. No automatic carryover, expiry, proration or annual reset is assumed; HR configures subsequent periods explicitly. Missing setup/eligibility is shown as a dash rather than a fictitious available balance.

All allowance edits require HR, a reason and a current version, and are audited. Overlapping periods and balances below approved/reserved usage are rejected. Start-date edits cannot invalidate existing active annual leave.

## Counting and approval

Annual leave requires 12 continuous months and a configured period covering the entire request. Working days follow scheduled roster dates (including weekend shifts), counted once per date; explicit OFF/ONCALL dates are not charged. Fill gaps in the roster first. Split requests across allowance periods. Annual requests have a 90-calendar-day input limit; other leave permits up to 366 days so maternity leave is not limited to 90 days.

Pending/reviewed annual requests reserve balance; approval consumes it; rejection/withdrawal or permitted cancellation releases it. Working dates are snapshotted and rechecked before review/approval. A changed set of working dates requires withdrawal and resubmission. Existing attendance, frozen timesheets, version checks, employee/team scope and original-shift restoration continue to apply. UI previews are advisory; submission and approvals validate the balance under the employee transaction lock.

Special leave does not consume annual quota. Reviewers verify the event, duration and relevant supporting documents/agreements before executive approval. Only a reference is stored; documents are verified through the existing HR process. The app does not calculate pay or payroll deductions. Sick leave has no invented annual day cap. Event entitlements are reference rights, not caps on better company terms.

## Legal references checked 23 October 2026

- [UU 6/2023, labor extract, Article 79](https://jdih.kemnaker.go.id/asset/data_puu/2023UU06_Naker.pdf): at least 12 working days after 12 continuous months. Implementation terms belong in the employment agreement, company regulation or collective agreement.
- [UU 13/2003, Articles 80–82 and 93](https://jdih.kemnaker.go.id/asset/data_puu/peraturan_file_13.pdf): sick leave, menstrual leave, religious duties, miscarriage and specified family events. These are not an annual pool of 12 days. Marriage 3 days; child marriage/circumcision/baptism 2; specified immediate-family bereavement 2; household-family bereavement 1.
- [UU 4/2024, Articles 4 and 6](https://peraturan.bpk.go.id/Download/349268/UU%20Nomor%204%20Tahun%202024.pdf): maternity at least 3 months, up to 3 more for special conditions with a doctor's certificate; miscarriage 1.5 months or according to doctor/midwife recommendation; husband's childbirth accompaniment 2 days plus up to 3 additional days or as agreed, miscarriage accompaniment 2 days. The form accepts maternity periods spanning 3 months and requires a doctor reference for additional time. HR checks applicable special conditions and any better company terms.

The statutory minimum is the default. Company-specific period/carryover and historical usage require HR confirmation; the software cannot infer them from attendance or team membership. No gender/medical eligibility is inferred from names or profile data.

## Deploy and verify

Use the existing `deploy/batch34.sh` after pulling `feature/hrm-v1-foundation`. It backs up SQLite, builds the app, runs migration `2026_10_23_000010_add_leave_allowances`, refreshes Blade cache and exits maintenance. The migration adds tables/nullable fields without rewriting or deleting attendance, requests or timesheets.

- Desktop and PWA: open/close Request Leave, keyboard Escape, select a leave type, invalid submission preserves the form and reopens the modal.
- HR: set actual employment date and reconciled allowance; check total, usage, pending and available columns.
- Employee: request working days across an OFF day; verify preview and pending balance. TL/HR reviews, Executive approves. Inspect schedule and balance.
- Reject/withdraw another pending request and verify released balance. Check cross-team isolation and inspect audited allowance changes.
- Confirm NIK is on a separate line, HRM appears in navbar, and each menu retains its content heading.

Batch 5 remains deferred. Face evidence, geofencing, maps and attendance collection are unchanged.
