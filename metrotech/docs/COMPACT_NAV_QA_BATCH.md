# Metrotech HRM — Compact Navigation + Synthetic QA Account Readiness

## Navigation
Owner sees five primary workspace links: Dashboard, Employees, Attendance,
Leave, Timesheets. A native expandable **Management** group contains
Organization, Worksites, Schedules; it opens automatically on a selected
management page. On small screens the same group appears inside the existing
mobile menu. Employees without Owner permission still have their own Schedules
link, without Management. No new privileges are granted.

Payroll, Reports, Settings remain present in the URL/authorization registry
but are hidden from the sidebar/dashboard while unfinished. This is navigation
only; no capability deletion, DB change or permission relaxation.

## Dedicated synthetic QA employee (optional; not automatically activated)
Existing create-employee still provisions inactive users with unusable passwords.
For controlled staged attendance testing, an operator can create a disposable
employee using Add Employee:
- Badge ID starting with `QA-`, for example `QA-ATT-001`
- Email `qa-attendance@example.invalid` (test-only non-routable domain)
- Company PT Metro Tech Indonesia (or another *authorized dummy* company),
  valid Department, Position, and Assigned Shift
- Assign that employee to an active Worksite of the SAME company
- Never use real employee identity, real personnel photos, or shared credentials.

The new management command **defaults to READ ONLY** and confirms:
strict synthetic identity, linked nonprivileged account, employee active,
valid same-company shift, authorized active Worksite, zero groups/permissions,
and no known violations.

Readiness check (replace N with the disposable employee's actual ID):
```bash
docker exec metrotech-hrm-dev-web-1 python manage.py qa_employee_access --employee-id N
```
No password, account status, evidence or payroll records are changed.

### Activation is a SEPARATE, explicitly approved future test action
Do NOT run unless Owner approved the synthetic QA login and privacy policy;
Worksite GPS must be real approved test-site coordinates, and staged capture
stays disabled until privacy/retention controls are separately approved.
Only then may a trusted VM operator run:
```bash
docker exec -it metrotech-hrm-dev-web-1 python manage.py qa_employee_access --employee-id N --activate --confirm-synthetic-qa
```
This requires a TTY and asks twice for a password through getpass (never
passed via command-line options or printed). The password must pass Django's
configured validators. Refuses normal, privileged, already-active, or
incorrectly associated accounts. Use a password manager.

After QA exercise, disable the account (blocks while the user has an open punch):
```bash
docker exec metrotech-hrm-dev-web-1 python manage.py qa_employee_access --employee-id N --deactivate --confirm-synthetic-qa
```
This makes the account inactive and password unusable. Check audit needs first.

## Current safety scope
- QA activation has not been requested or performed.
- Staged Clock In/Out remains OFF via compose flags; no real selfie/GPS collection.
- Horilla attendance, overtime, payroll and past punch evidence are untouched.
- PWA installation/camera/GPS on a real phone has NOT been re-tested this batch.

## Deploy
Wait for GitHub Actions `metrotech-dev` green at the batch head, then:
```bash
cd /opt/metrotech-hrm && git pull --ff-only origin metrotech-dev && bash metrotech/deploy/upgrade-dev.sh
```
Only HRM web is recreated by the established guarded upgrade script; WMS,
Beszel, and Akamai Alarm must remain untouched.

## Smoke tests
1. Owner sidebar displays five primary links plus expandable Management.
2. Organization, Worksites, Schedules appear under expanded Management.
3. Management auto-opens when viewing Worksites.
4. Mobile menu displays the same grouping and direct links work.
5. Payroll, Reports, Settings do not appear as incomplete menu entries.
6. Employee and HR roles cannot see Owner Management; staff Schedules link remains.
7. Worksite 403 for non-owner, protected Employee Owner Edit, and previous HRM
   security checks unaffected.
8. `qa_employee_access --employee-id N` reports READ ONLY; do not activate yet.
9. Staged Clock In/Out remains OFF; no payroll writes.
10. HRM healthy, WMS/Beszel/Akamai Alarm still operating.
11. When practical, perform a separate PWA test on actual phone and mark it
    PENDING until someone runs it.
