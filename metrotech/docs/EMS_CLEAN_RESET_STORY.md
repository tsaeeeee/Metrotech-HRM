# Metrotech HRM — Clean EMS UI + Fresh Demo Story

## Contract

**Visual presentation only:** remove visible "Development Preview" badges,
placeholder subtitles, decorative paragraphs and internal-dev footer; this
does NOT change `DEBUG`, Docker environment, authentication, data privacy,
security lockdown, feature gates or release readiness.

Theme CSS uses EMS production design values:
- navy: #0b3768
- background: #f5f7fb; ink: #253249; border: #e2e8f0
- topbar: 60px navy; sidebar: white, 244px
- fields: 36px height, 6px radius; labels and tables: 12–13px.
- original source: `Metrotech-ERF-Sys`, `production-erf`,
  `public/ems-theme.css`, `public/assets/metrotech-favicon.svg`,
  `public/assets/metrotech-logo.png`.

The original favicon is checked in locally and is used for the PWA SVG and
generated PNG launcher artwork. The original horizontal EMS logo PNG is
currently served from GitHub Raw via HTTPS (needs internet); self-host the
binary asset after a vetted transfer from the EMS repository. Never invent
a new logo or change its color/shape.

PWA: installable standalone start URL `/metrotech/`, no cached HR pages,
no offline biometric evidence, network-only authenticated flows.

## Clean demo data: safest approach, **not in-place truncation**

Keep old HRM PostgreSQL database + verified private backup for rollback, and
create a NEW database on the same HRM-only Postgres service. No WMS, EMS,
Beszel or Akamai DB/volumes should be modified. New HRM view starts empty.
Actual removal of archived old data/backups is deferred until approval.

Inspect current HRM environment FIRST:
```bash
cd /opt/metrotech-hrm
bash metrotech/deploy/prepare-clean-hrm-dev.sh --inspect
```

Apply in an approved *maintenance window*, only after green CI and after
reviewing the risks; authentication sessions/old account data will disappear
from the new HRM site and you need to enter a new Owner password.
```bash
bash metrotech/deploy/prepare-clean-hrm-dev.sh --apply
```
The script demands the literal `SWITCH-HRM-DEV-DATABASE`, checks >= 4 GiB
storage, copies the HRM env, verifies pg_dump with pg_restore --list,
creates a new database, updates only `METROTECH_HRM_DB_NAME`, calls the
existing **HRM web-only** guarded deploy, then calls `createsuperuser`
interactively. It doesn't drop/delete databases or volumes. Read the backup
path printed if anything fails. No passwords are echoed or saved in logs.
Do NOT use on production or before checking that Docker's app host/DB
targets are the HRM-dev containers.

## One clean story, user-driven (dummy data only)

1. OWNER: log into the new database, use **Organization** to create
   `PT Metro Tech Global`, its Department and Job Position(s).
   No company is pre-seeded to fake this step.
2. OWNER: add one *synthetic HR/Admin* Employee with badge `QA-HR-001`,
   email `qa-hr@example.invalid`, company PT Metro Tech Global and valid
   department/job position. Employee creation intentionally leaves login
   disabled/unusable.
3. OWNER or authorized operator: **read-only first**:
```bash
docker exec metrotech-hrm-dev-web-1 python manage.py qa_hr_admin_access --employee-id ACTUAL_ID
```
   Activation is separately gated by `--activate --confirm-synthetic-hr`,
   with a real TTY and strong password prompt. This grants only employee,
   shift, worksite and attendance read rights. No superuser/staff/payroll.
4. QA HR/Admin: create one shift, then one active **dummy test worksite**
   with approved nonresidential location coordinates and appropriate radius.
   QA HR may edit only records in their employee's assigned company.
5. QA HR/Admin: add exactly one synthetic Staff Employee, badge
   `QA-STAFF-001`, email `qa-staff@example.invalid`,
   company PT Metro Tech Global, selected shift.
   Assign staff to authorized Worksite.
6. STAFF account readiness:
```bash
docker exec metrotech-hrm-dev-web-1 python manage.py qa_employee_access --employee-id ACTUAL_ID
```
   Activate only with a separate explicit TTY password command after Owner
   approves the disposable test identity. Staff can view their own Attendance,
   Leave, and own staged Timesheets.
7. **Clock In/Out end-to-end** is still guarded by
   `METROTECH_PUNCH_ENABLED=0` by default. Require explicit Owner privacy
   approval, a tested live location at the approved site, consent,
   `METROTECH_PUNCH_PRIVACY_APPROVED=1`, and retention days (30 agreed for
   test planning) before enabling ONLY disposable staged captures.
   Camera/GPS/browser metadata can still be forged; never present it as
   production-grade liveness or location proof.
8. OWNER: review staged Clock In/Out evidence in Timesheets.
   STAFF: see only own staged sessions and accepted staged hours.
   **Never** write these sessions into Horilla attendance/payroll until a
   separate audited synchronization exists.
9. Leave currently supports read-only history, NOT a full request/approval
   flow. Keep scope honest for this prototype.
10. Once ready, UAT PWA on actual mobile hardware: install, icon/launch,
    no stale cache, camera permission, GPS permission and employee UI.

## Release checks
- GitHub Actions tests, migration consistency check and SHA image publish
  must be green.
- Only after that: HRM-only upgrade script.
- No production payroll, no real employee profile or photo.
- PWA status remains PENDING until personally re-tested on phone.
- Old HRM DB is preserved for rollback until a separate cleanup approval.
