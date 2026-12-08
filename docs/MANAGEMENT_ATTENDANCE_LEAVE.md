# Attendance and leave policy — management review

Current operational guide: [HRM flow and setup](HRM_FLOW_AND_SETUP.md). Weekly Timesheets are retired.

This is an opt-in implementation of the internal draft marked effective 1 November 2026. Installing it does not switch on the rules, backdate decisions, regenerate October demo records or send payroll email. No biometric matching or payroll formulas were added.

## Configure in staging

1. Use an isolated copy of HRM with its own SQLite volume and mail disabled. Run the standard additive migrations. Leave `HRM_COMPANY_POLICY_ENABLED=false` initially.
2. HR: in User Access, assign a Team Lead to each active team. In Teams → Edit, appoint the Group Leader by account. Choose separate people for both stages; appoint an alternate Team Lead where the lead also submits personal requests. An unassigned team has **no** final approver; there is no silent Executive fallback. Check active accounts, employee start dates, legacy allowance periods and outstanding requests before the switch. Approvals already in progress move to the assigned approvers.
3. Verify registered data-center coordinates against real devices indoors. Set `HRM_COMPANY_POLICY_ENABLED=true` on staging; recreate app and worker with the updated environment. Confirm the effective radius on the worksite and on the punch screen. Do not switch production until UAT is complete.
4. An Executive can decide Payroll as before. Founder uses Monthly Report; assigning a Group Leader for one team grants no payroll role or access to other teams' attachments.

## What to demonstrate

| Area | Scenario and expected result |
|---|---|
| Annual leave | At the first service anniversary 12 working days are available; before that HR needs written advance authorization. January opens a fresh 12-day baseline. HR selects 15 only with that year's approved evaluation reference. Carryover starts at zero and needs written authorization. A legacy non-calendar period is never silently converted or duplicated. |
| Submission and cancellation | Annual leave starting on H+6 fails; H+7 passes if roster and balance permit. Sick and special leave retain separate event rules. Attach a private document. A future approved leave stays booked until cancellation is approved and original shifts can safely be restored. |
| Authority | Employee → assigned Team Leader → designated Group Leader. Check own, other-team, revoked delegation and same-reviewer cases through both the form and the task inbox. Founder gets no routine final decision solely by role. |
| Shift location and time | Try 29.9 and 30.1 metres; stored large radii are capped without rewriting them. On time, exactly 15 min late and just over 15 min should produce different results. For a locked current shift, submit a late unlock, approve both stages, then punch with fresh selfie and GPS. The successful punch is never backdated to the request. |
| Missing checkout and mobile | An open session blocks a new shift. Submit actual end time and break minutes; check evidence, approve, then clock in again. Approved correction does not add a fictitious raw punch. An 8.5-hour Mobile session with 60 minutes unpaid break is 7.5 effective hours. Mobile does not have a site radius. |
| Roster | Roster days are chosen by the company, not fixed weekends. A sixth regular day in a Monday–Sunday week is refused. Changes to previously assigned days require both stages; a stale proposal cannot overwrite another edit. New regular assignments are still set by HR. |
| Rest and on-call | Register OFF/ONCALL in the roster. Submit a rest-day work or on-call request; record actual intervals, then verify as Team Leader. Non-emergency work starts after final approval. Overlapping intervals are rejected. Standby alone contributes zero hours. |
| Founder report | Select a month based on the work date. Compare measured attendance, late sessions, annual leave days, other approved requests, operational decisions and verified rest/on-call hours. Unmeasured legacy sessions are identified separately. No automatic sanctions or compensation changes. |

## Limits

- Selfie evidence remains the current identity mechanism; face recognition is deferred.
- Device GPS uncertainty can exceed 30 m indoors. Do not relax the perimeter to compensate; record an evidence incident and review the attendance evidence. Technical failures alone do not establish absence.
- For a missed shift with no raw punch, the evidence incident records the decision; the incident does not create worked hours. Attendance requests can correct a completed session or resolve a missing checkout; creating a manual session without a Clock In is not supported. Approved time corrections and raw punches remain distinguishable.
- The monthly report is available in the app; it is not a scheduled Founder email. It is operational information, not a payroll reconciliation or determination of statutory benefits. Management remains responsible for classifying emergencies and written exceptions.
- Run the existing full Laravel suite and the UAT cases above on the staged release. Switch the flag off to stop applying the policy; retain migrations and audit records. Do not use a destructive reset or migrate rollback as a toggle.
