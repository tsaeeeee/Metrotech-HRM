# Metrotech HRM — OUTSTANDING CHECKPOINT / MVP v1

> Historical implementation notes. Weekly Timesheets are retired as of the 8 December 2026 update. Use [HRM flow and setup](HRM_FLOW_AND_SETUP.md) for current menus and approvals.


**Tanggal baseline:** 2026-10-19  
**Source of truth:** development branch `feature/hrm-v1-foundation`  
**MVP scope LOCKED:** Batch 1 → Batch 2 → Batch 3. No recruitment, performance, payroll, asset or helpdesk expansion until these three pass end-to-end acceptance.

## Links / Issues
- [Batch 1 — Employee accounts, role provisioning, team scope](https://github.com/tsaeeeee/Metrotech-HRM/issues/1)
- [Batch 2 — Clock In/Out, selfie, GPS/geofence, MapLibre](https://github.com/tsaeeeee/Metrotech-HRM/issues/2)
- [Batch 3 — Weekly timesheet, correction, owner approval](https://github.com/tsaeeeee/Metrotech-HRM/issues/3)

Each issue contains implementation checkboxes and tests. Close an issue only after CI **and** a documented VM/browser acceptance run. Individual tasks must not be marked complete merely because schema or UI mockup exists.

## Hotfix & Monthly Roster Planner implementation — pending VM/browser QA

- **Activation hotfix:** `/activate/{token}` no longer uses the guest-only route group; a signed-in HR account sees an explicit safe account-switch screen. Viewing an invitation does NOT consume it. Activation consumes the token only after a valid password is submitted while signed out. An already expired/used token still requires HR to issue a new link.
- **Monthly Roster Planner:** [GitHub issue #4](https://github.com/tsaeeeee/Metrotech-HRM/issues/4). Spreadsheet-style monthly team grid, selectable code per day, real counts and hours, OFF/ONCALL marks, bulk date-range fill, MS worksite policy and overnight/overlap checks.
- **Database:** migration `2026_10_19_000007_create_roster_day_marks` creates ONLY a new table. Backup SQLite before deployment. Old weekly Roster and Shift Templates remain in place.
- **ONCALL/OFF semantics:** labels are non-working 0h entries; not attendance sessions and do not count toward 8-hour Mobile shifts. Day-mark writes and cancellations are audited; changes to a shift with attendance evidence are denied by the planner.
- **UI scope deliberately postponed:** drag-to-select cells, public holiday coloring, automated generation, per-month backup team and month notes are not built in this initial grid. Range-fill for a single employee is supported instead.
- **Acceptance still needed:** reissue an unused link for the previously failed dummy activation (the old link may really be used/expired), test activation both inside and outside HR session, test grid MS worksite and OFF/ONCALL in browser, check Employee schedule reflects planner. Do not close Batch 1 or Issue #4 before browser verification.

## UAT & Schedule UX update — 2026-10-20

**User-reported browser checks:** remaining ST-06/07/08/09/10/14/15 PASS, RP-01/02/03 PASS; together with the earlier smoke test this means all **18/18 Batch 1 smoke checks passed** on the tested version, including activation, isolated Team Lead schedule, deactivation and initial Monthly Planner cell/range edits. Treat as user-reported UAT evidence, not an independently replayed browser run. Batch 1 remains open if full password recovery/admin restore beyond inactive invitation renewal is a required release gate.

**New design decision (implemented in dev; NOT yet deployed/tested in browser):**
- Sidebar Scheduling shows only **Shift Templates** (code/hour master) and **Schedule** (the monthly grid). The previous weekly Shift Roster survives as the **Schedule Details** view linked from Schedule, preserving manual detail edit/history views; database tables and assignment APIs remain intact.
- Calendar editor supports single-cell click, mouse drag rectangular selection, Shift+click rectangle, Ctrl/Cmd+click toggle, and touch-friendly **Multi-select** mode. A single editor can set an active code, OFF, ONCALL, or CLEAR for up to 400 explicitly selected cells. For MS, select the assigned worksite. No separate Fill Range button in primary grid.
- Exactly selected cells change, not inferred ranges. Validation is server-side; all changes are atomic and audited. Past shifts and shifts with attendance evidence are protected, including the legacy Schedule Details mutation endpoints.
- No schema migration for this schedule UX change. CI green is required before VM deployment; browser UAT of drag, touch, multi-employee selection, CLEAR and conflict rollback remains outstanding.
- **NOT implemented:** visual drag-preview with realtime unsaved changes, undo/redo, keyboard copy-paste from Excel, public holidays and payroll; do not claim them in release notes.

## Batch 2 — Controlled attendance pilot implementation (DEV ONLY)

- Backend GPS and private selfie punches + 30d prune command, employee screen with live MapLibre/OpenFreeMap, role-scoped records and GPS review were implemented.
- **Default feature gate is OFF**. Only explicitly allowlisted dummy emails may punch when pilot is enabled. No real staff evidence should be collected until security/runtime and privacy sign-off.
- New review and pilot tests are in CI. For detailed acceptance gates and scheduler setup see [Batch 2 checkpoint](BATCH2_ATTENDANCE_CHECKPOINT.md).
- In the Docker dev runtime, maps and camera must be tested on mobile before signoff; browser-only anti-spoof is NOT sufficient for production.
- No schema migration is required for this increment; attendance migration 000005 is already present.
- Batch 2 remains outstanding until the phone UX, private evidence retention runner, real runtime hardening and liveness/threat model pass.

## Existing foundation (not outstanding)

| Area | Baseline status | Notes |
|---|---|---|
| Authentication and role-based dashboards | Available | Existing HR/Admin, Executive, Team Lead, Employee roles; self-service account provisioning NOT wired. |
| Organization | Available | Departments, positions, employees, teams, worksites with HR CRUD and audit. |
| Scheduling | Available | Templates; weekly roster; MS worksite requirement; Mobile minimum planned 8h; overnight/overlap checks. |
| HRM UI v2 | In development branch | Blue gradient, actual database KPI, organization/scheduling styling; verify latest VM deployment separately. |
| TLS/domain | HTTPS route reported reachable | Domain `hrm.metrotech.tech` has existing Nginx and Certbot cert; verify reverse-proxy target, secure cookies and loopback port before collecting private attendance data. |
| Attendance model | Backend foundation only | Migration `2026_10_19_000005_create_attendance_records` + models and `AttendanceRules` in source. No public punch endpoints, camera upload or live map yet. Do not mistake passing schema tests for attendance readiness. |

## Current progress — 19 October 2026, Batch 1 code complete / VM validation pending

- **Source:** `85506b6b` (Batch 1 implementation on development branch).
- **CI:** [Run 39258855409](https://github.com/tsaeeeee/Metrotech-HRM/actions/runs/39258855409) — **54 tests / 401 assertions pass**, Docker build passes.
- **Implemented:** one-time hashed, expiring employee activation; no default passwords; user↔employee linking; HR User Access UI; disabled-account session checks; explicit Team Lead→Team assignments; employee profile and scoped My Schedule; scoped Team Schedule; regression tests.
- **Still required:** VM SQLite backup + `000005`/`000006` migrations + secure HTTPS activation flow in real browser + cross-team/role browser QA. Link delivery is manual by HR; automated email invitation and reset workflow are not implemented.
- **Deployment caution:** `hrm.metrotech.tech` runs an internal PHP development server behind host Nginx. Use **dummy employees only**, and do not collect real selfie/GPS evidence before production runtime, secret handling and retention hardening.
- **Gate:** Do **not** close GitHub Issue #1 until HR can provision dummy Employee, share activation link securely, verify login, see My Schedule and Team Lead cannot see other teams.

## Batch 1 — Employee Accounts [OUTSTANDING]

**Outcome:** actual Employee users can activate accounts securely, authenticate and see ONLY their own schedules; scoped HR, Team Lead, Executive permissions are enforceable.

1. [ ] Provision from Employee Directory, activate/deactivate, password invitation/setup or approved secure fallback.
2. [ ] Link `employees.user_id` one-to-one with `users`, use active Employee status, enforce uniqueness, no default passwords.
3. [ ] Define Team Lead ↔ Team scope separately from Employee membership; prevent cross-employee/team IDOR.
4. [ ] Employee self-service pages: Profile, My Schedule.
5. [ ] HR user access management + safe audit of role/account actions.
6. [ ] Test expired/replayed activation, disabled account, team change, role scoping and reset.

**Gate to Batch 2:** Employee dummy successfully logs in and sees ONLY their own scheduled shifts.

## Batch 2 — Attendance [OUTSTANDING]

**Outcome:** mobile employee submits Clock In and Clock Out tied to roster with mandatory live camera selfie and GPS; backend validates and persists punch evidence securely.

### Map technical decision [LOCKED]

| Dimension | Decision |
|---|---|
| Geodata source | OpenStreetMap data |
| JS renderer | MapLibre GL JS, OSS, BSD-3-Clause |
| Hosted vector tiles | OpenFreeMap public instance (free/no API key; no SLA) |
| Primary visual | Positron light, blue/navy overlays matching Metrotech UI v2 |
| Reusability | Provider/style configurable, future self-hosted maps if public service insufficient |
| Required attribution | Visible OSM / OpenMapTiles credits per provider requirements |
| Employee map | GPS marker, accuracy circle, MS assigned worksite marker + geofence circle, explicit inside/outside result |
| Review map | Only saved IN/OUT points for authorized HR/Team Lead/Owner reviewer |
| "Live" scope | Current-position refresh **only while punch screen is open**. NO 24/7 location tracking, background movement history, or staff-location dashboard. |
| Service unavailable | Show coordinates/accuracy and worksite decision as text; do not block backend geofence just because tiles unavailable. |

Source references:
- MapLibre: https://maplibre.org/maplibre-gl-js/docs/
- OpenFreeMap plans/license/attribution: https://openfreemap.org/
- OpenFreeMap integration/styles: https://openfreemap.org/quick_start/
- OSM Foundation tile usage constraints: https://operations.osmfoundation.org/policies/tiles/

### Punch business rules
- **MS Team:** location/GPS on BOTH punches; validate active worksite, radius configured 100–150 m and accuracy threshold server-side, show live map/geofence.
- **Mobile Team:** live selfie + GPS on BOTH punches, no geofence/worksite requirement; minimum **480 elapsed minutes including breaks**. Early Clock Out saved with exception status (not discarded).
- **All teams:** current assigned roster (and overnight logical work date), server UTC timestamp, duplicate/replay/idempotency controls, inactive/cancelled assignment validation, strong per-user authorization.
- **Evidence:** camera capture (not selecting an old gallery photo as verified live capture), private file storage, validation/re-encoding, metadata stripping, hash, authorized retrieval, auto-delete photo evidence after 30 days; audit metadata stays.
- **Anti-spoof:** browser-only location/photo is NOT proof of authenticity. Introduce reasonable anomaly checks, review queue and tests; don't promise foolproof liveness/mock-GPS protection.
- **Security preflight:** HTTPS required; use production-capable PHP server, secure session/auth, controlled storage and rate limits before testing real persons. Current PHP `artisan serve` in Docker is still a POC.
- **Tests:** MS inside/outside/bad accuracy; Mobile any valid GPS/8h rule; shift 22:00–06:00; double submit, missing punch, invalid role, no image, expiry/retention, map offline.

**Gate to Batch 3:** test Employee performs IN and OUT; HR sees accurate authorized points and status; early/mobile and out-of-range/MS exceptions behave correctly.

## Batch 3 — Weekly Timesheet & Approval [OUTSTANDING]

**Outcome:** audit-preserving weekly review and owner approval with selective date corrections.

1. [ ] Generate weekly employee and team timesheets from ACTUAL attendance sessions and roster; missed punches, hours and geofence anomalies visible.
2. [ ] Engineer views own week; Team Lead sees only mapped team; HR can review organization; Owner/Executive can finalize clean weekly approval.
3. [ ] No individual punch approval. Week reviewed as a summary, with affected dates only returned for correction.
4. [ ] Employee submits explanation/correction; HR/Team Lead review, preserve original GPS/selfie metadata, punch timestamps, revision and actor history.
5. [ ] Owner approves all-clean week; reopening previously approved week requires explicit reason and audit.
6. [ ] Date/timezone-aware overnight + staff transfers + failed punch exception edge cases; UI v2 weekly approval queue.

**MVP DONE** only when a dummy engineer can complete end-to-end:
HR create account + team + shift → Engineer login → GPS+selfie IN → GPS+selfie OUT → weekly summary → exception correction if needed → Owner approves → audit query and evidence retention work.

## Explicitly deferred
- Leave/absence requests and balance (unless needed as a limited manual timesheet exception flag)
- Recurring/auto roster generation
- Payroll, bank transfer, encrypted payslip email
- Recruitment/onboarding workflow, performance, engagement, assets, helpdesk
- Organization-wide employee live tracking or geolocation background surveillance

## Checkpoint reporting convention
Every update should record: **Batch / GitHub issue / commit SHA / CI status / VM deployed? / tested by role? / blockers / next outstanding**. Never mark "Done" for a UI-only screen or foundation migration when actual user workflow is absent.
