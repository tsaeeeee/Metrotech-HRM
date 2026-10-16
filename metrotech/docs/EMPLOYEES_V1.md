# Employees Management v1 — Metrotech HRM dev

## Scope
- Employees directory and detail view are still read-only for employees.
- New forms: *Tambah employee* and *Edit employee* for explicitly authorized HR
  or the owner. Permissions for HR require `employee.view_employee` plus **both** `employee.add/change_employee`
  and `employee.add/change_employeeworkinformation`; a view-only permission is
  never sufficient. Superuser bypass applies within these Metrotech endpoints.
- Company is forced to the actor's own company for non-superusers; absent
  assignment denies creates/edits. Employees outside that company return 404.
- Company/department/job position must be consistently associated with the
  same company. This release requires explicit company M2M links on both.
- Badge IDs must be unique, emails must not collide with existing Horilla
  accounts, edits cannot change email/login username or account roles.
- The new linked Horilla account has **unusable password and is_active=False**.
  No user can log in until a separate secure activation workflow exists.
- Form write path uses transaction.atomic. No schema change; all model saves
  go through Horilla models (and their existing validation/audit behavior).
- No bulk uploads/exports, password management, payslips, account activation,
  deletion or changes to superuser employee profiles. Dummy data only.
- If a company/department/job-position selection is empty, create/assign
  the org structure in controlled staging before adding employees.
- Keep `METROTECH_LEGACY_LOCKDOWN=1`; old Horilla CRUD endpoints remain blocked.

## Limitations / next security gate
- Test with an actual HR account and separate dummy employee, in addition to
  automated form-policy tests. Validate permissions via direct URLs and CSRF
  under a non-superuser session.
- Audit upstream save signals, scheduler, bulk import and production audit log
  before working with actual personnel records.
- No write operations were attempted on a real employee database during coding. Functional create/edit must be verified with dummy data in dev before treating this as passed.
- Account activation, initial password flow and invitation email are **not**
  included. Do not manually activate users while these controls are pending.


## Phase 2 employee creation validation fix

- Horilla Employee.save() auto-creates EmployeeWorkInformation.
- Previous create logic copied that row's `pk` to an unsaved
  `assignment_form.save(commit=False)` instance, which retained
  `_state.adding=True`. Horilla calls `full_clean()` before saving;
  Django may report an existing `employee_id` as a duplicate.
- New creation flow updates the **existing saved** WorkInformation instance
  in place with the five whitelisted assignment fields. This preserves its
  persisted state and avoids duplicate OneToOne validation.
- ValidationError field messages are now attached to the form (only
  allowlisted fields). Hidden-field failures disclose only the field name;
  logs never include submitted field values.
- Rebuild and exercise with dummy data only; code inspection and unit tests
  are not a substitute for live integration testing.
