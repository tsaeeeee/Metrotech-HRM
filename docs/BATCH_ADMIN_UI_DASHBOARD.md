# Metrotech HRM — Admin UI + Attendance Dashboard Batch

Status: **implemented on `feature/hrm-v1-foundation`; browser UAT pending**.
Date: 2026-10-21.

## Feature scope

### Metrotech Select (progressive enhancement)
- All ordinary single-value `select` elements in the authenticated HRM app are enhanced into the same compact Metrotech dropdown: blue selected row, checkmark, soft popover, keyboard arrows, Enter/Space, Escape, type-to-jump, and click-away.
- Existing native select remains the value source. Its `name`, `required`, selected value and `change` event continue to drive all Laravel forms, filter submissions and planner shift selection. The original field remains functional if JavaScript fails. Multi-select fields (if any) are left native.
- Modal edit dialogs host dropdown menus *inside* the dialog to preserve top-layer focus. Safari/Android visual UAT required, especially keyboard/focus handling.

### Attendance Records Evidence
- Each session's Evidence cell shows `IN` and `OUT` as compact rows; each row has a private photo link (if retained), a per-punch map action and GPS accuracy.
- Existing scoped evidence and GPS view permissions remain server-side; photo retention policy is unchanged. No raw personal coordinates are shown in the main records table.
- Verify one IN only, completed IN/OUT, expired photos, Executive, Team Lead and Employee access restrictions.

### HR / Executive Dashboard
- Recent Activity removed from the dashboard layout in favor of **one Attendance by Team horizontal stacked bar chart**. The chart uses actual scheduled shifts and their recorded attendance, grouped by team, with filters Today / Last 7 Days / Selected Month. Categories:
  - Completed: valid attendance session;
  - Open: Clock In recorded but Clock Out pending;
  - Needs review: insufficient hours or needs_review;
  - No punch: shift ended without attendance session;
  - Upcoming: scheduled shift not yet ended without attendance.
- The trend is **not payroll approval**, and no unrecorded future shift is counted as missed attendance.
- Upcoming Shifts panel replaced with a **compact Operations Calendar**. Dates show scheduled shift markers, attendance issue markers, and notes markers. Click a date to view its scheduled/completed/issues totals. HR can add/change/clear a 200-char day note; Executive can only read.
- Date notes are stored in a separate table via migration `2026_10_21_000008_create_dashboard_notes.php`, `updated_by` attributed. Changes write metadata-only `master_audit_logs` records without copying note content into audit details.
- All other dashboard KPI / quick links remain. No modification to scheduling or attendance validation, user permissions or evidence files.

## Deployment controls
1. **Verify CI green**, branch HEAD matches expected SHA, and clean tracked working tree. Only deploy to HRM VM folder `/opt/metrotech-hrm-v1`.
2. Back up the SQLite DB via SQLite online backup API and `PRAGMA quick_check`, and copy the private `.env`. Preserve current attendance pilot allowlist.
3. Build *only* Compose `app` service. Run `php artisan migrate --force` with the same image, writing only new dashboard_notes table, with DB volume mounted. **Do not use migrate:fresh / drop volumes / reset test attendance**.
4. Recreate HRM `app` without dependencies; verify HTTPS, routes, migrations, image health and existing Clock In/Out.
5. Retention scheduler, liveness and production PHP runtime requirements from Batch 2 are **not resolved by this UI batch**.

## UAT checklist
- [ ] Safari iPhone and desktop Chrome: all dropdowns use Metrotech design and selected values remain correct after form submit; opening Shift Edit dialog shows menu *above* modal.
- [ ] Keyboard: Tab to a dropdown, ArrowUp/Down, Enter, Escape and type-to-jump. Selected option and labels remain accessible.
- [ ] Schedule Team selector correctly filters, same for role/team and worksite selects, no unexpected form submission on opening.
- [ ] Attendance Records Evidence is two compact rows, each with its *own* private photo and map action (check IN-only state).
- [ ] Chart handles zero shifts, one team, multiple teams, unpunched future shifts and missed past shifts.
- [ ] Chart filter Selected Month respects currently viewed calendar month.
- [ ] HR note create/update/clear works; Executive cannot edit; unauthorized POST returns 403; no staff PII leaked into audit.
- [ ] Month arrows navigate and selected day details update without reload.
- [ ] No regressions on mobile Capture full-screen, camera/GPS, role access, Clock In/Out, geofence or retentions.
