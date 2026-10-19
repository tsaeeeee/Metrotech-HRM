# Metrotech HRM v1 — Domain Architecture

Status: **proposed**, not yet migrated or deployed. This design is independent of the Attendly codebase.

## Modular Laravel application
Keep a small monolith, with isolated domains/services and authorization policies:
- Organization: Department, Position, Employee, Role/Permission.
- Worksites: available GPS sites and effective radius.
- Scheduling: ShiftTemplate, ShiftAssignment, Team/TeamMembership.
- Attendance: AttendanceSession, PunchEvidence, AttendancePolicyResolver, GPS validation and audit.
- Timesheets: WeeklyTimesheet, DailyEvaluation, ReviewAction/Correction.
- Leave and Payroll: add later; never couple salary to attendance storage.

## Schema sketch
| Table | Important fields / relation |
|---|---|
| departments | id, code, name, status |
| positions | id, department_id, title, status |
| employees | id, user_id, position_id, employee_number, status; department via position |
| teams | id, name, policy_type (`ms` / `mobile`), status |
| team_memberships | employee_id, team_id, effective_from/to, is_lead |
| roles, permissions, assignments | role-based authorization with scope; Executive department does not confer privileges |
| worksites | id, name, coordinates, geofence_radius_m, max_accuracy_m, timezone, status |
| shift_templates | id, name, start_local_time, end_local_time, crosses_midnight, expected_minutes |
| shift_assignments | id, employee_id, team_id, work_date, shift_template_id, worksite_id nullable for mobile, assigned_by, status |
| attendance_sessions | id, employee_id, work_date, shift_assignment_id nullable for mobile, policy_snapshot, clock_in_at_utc, clock_out_at_utc, duration_minutes, status |
| attendance_punches | id, attendance_session_id, type, occurred_at_utc, latitude, longitude, accuracy_m, distance_to_worksite_m nullable, selfie_private_path, evidence_hash |
| attendance_events | id, actor_id, subject_employee_id, session_id, action, metadata, recorded_at_utc |
| weekly_timesheets | id, employee_id, week_start, status, totals, version, approved_by/at |
| timesheet_review_actions | id, timesheet_id, actor_id, action, work_date nullable, reason, created_at |

Write immutable original punches and append corrections as signed actions; reports use an explicitly documented corrected-effective view. Record the policy/assignment snapshot on punches to avoid retroactively changing historical evaluations when a team/worksite changes.

## Important invariants
1. MS policy: active shift plus worksite; server enforces GPS boundary on both punches.
2. Mobile policy: recorded location is evidence but never enforces a site boundary; min 480 elapsed minutes, breaks included.
3. Store **actual** early checkout; evaluate insufficient hours separately.
4. Store timestamps as UTC instants, preserve work_date from shift/session; checkout may be next local calendar date.
5. Prevent duplicate active sessions per employee with database constraints and idempotent punch submissions.
6. Database transaction + file storage compensating cleanup needed to avoid orphaned selfie evidence.
7. Selfie media is private, authorized by subject or delegated role. Include retention and deletion with audit; no raw public storage.
8. Separate privilege checks for payroll and Executive dashboards; requests are always restricted by employee/team scope.
9. Use migrations, tests and explicit backward compatibility; don't repurpose old Attendly `branches` records in the running POC.

## Infrastructure
- Dev VM has multiple running projects and limited RAM. Do not install host-wide PHP/Composer or use global Docker pruning.
- New application should use a **new directory, compose project, DB file/volume, container name and host port** separate from the existing Attendly evaluation POC.
- Keep separate `.env` and runtime data outside Git, with file permissions and explicit backup/restore drills.
- For web/mobile camera and GPS, deploy behind trusted HTTPS; HTTP public IP is only suitable for superficial UI evaluation, not real credentials/evidence.
- Keep SQLite for first small POC; measure concurrency/locking before choosing PostgreSQL.
- For public production, replace PHP built-in dev server with production-appropriate PHP runtime + HTTP server and add security headers/rate limits/monitoring.

## Suggested PHP folders (implementation to be generated from official Laravel skeleton)
```
app/
  Domain/
    Organization/
    Worksites/
    Scheduling/
    Attendance/
    Timesheets/
    Leave/
    Payroll/
  Policies/
  Http/Controllers/
  Http/Requests/
resources/
  css/
  js/
  views/components/
  views/layouts/
tests/Feature/
tests/Unit/
docs/
```

No source files, logos, copyrighted page layouts, or detailed source logic from Attendly are copied into this project.
