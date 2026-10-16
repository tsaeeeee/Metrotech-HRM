# Metrotech HRM — Staged Punch Capture + Employee Edit Batch

## Shipped in one functional batch
- Directory action column: **Edit** shortcut for authorized, non-superuser employee records.
  Generic HR editing of superuser accounts remains forbidden by view permissions.
- Employee detail shows **Assigned Shift**.
- Owner and company-scoped HR employee editing still use existing validated
  Horilla models; credentials/roles/payroll fields are not editable.
- New `metrotech_punch` Django app + initial migration creates only the
  `metrotech_punch_punchsession` table and indexes. No Horilla attendance,
  overtime or payroll table/schema changes.
- Browser staged **Record Clock In / Clock Out** with fresh selfie + GPS.
- Capture backend independently validates session, active linked employee,
  shift/company membership, selfie size/content, server-configured office
  geofence and GPS precision. Timestamps originate on server.
- One open staged session per employee, enforced by a PostgreSQL conditional
  unique constraint and employee-row serialization in a transaction. Duplicate
  or invalid transitions return safe 409/4xx responses.
- Selfies are encrypted with Fernet before insertion in PostgreSQL's binary
  fields, NOT placed under Horilla's publicly served media directory.
  Their decryption requires the stable Django SECRET_KEY in the HRM web process.
- Private image endpoint returns no-store, nosniff responses and permits only
  the owner or the employee whose punch it is. Never paste such URLs into
  public messages or share credentialed browser sessions.
- Owner-only review UI appears in Timesheets for staged punches of the selected
  week; Accept/Reject actions are CSRF-protected and permit a completed,
  pending session to be decided only once. Decisions are audited by reviewer
  and timestamp, and do not alter Horilla attendance or salary.
- Employees see only their own staged punch history. Team attendance summaries
  continue to use existing Horilla read-only activities.

## Safety gate
`METROTECH_PUNCH_ENABLED=0` by default, EVEN in the dev Compose overlay.
Without verified server-side office coordinates the write endpoint also fails
closed. The first smoke test batch must be performed without enabling capture.

The operator may later set `METROTECH_PUNCH_ENABLED=1` in
`/opt/metrotech-hrm/.env.metrotech` **only after**:
1. Choosing approved office coordinates and validating reasonable site radius,
   field-tech remote-site exceptions, privacy/retention policy and account roles;
2. Creating a throwaway, authorized dummy employee account with company and
   shift (existing newly created accounts are inactive/unusable by default);
3. Testing migrations, CSRF, binary field encryption and per-company access
   on a disposable dataset, NEVER using real personnel photos in preview;
4. Understanding this is not an anti-spoof system: browser GPS and JPEG claims
   can be forged. This cannot be used as payroll-grade presence proof.

## Photo security and retention notes
- Ciphertext is tied to the persistent Django SECRET_KEY with a namespace
  separator. Do not rotate that key until existing photos have been re-encrypted
  or consciously purged, with DB backups handled too.
- Records/photos live in PostgreSQL and therefore also appear encrypted in
  database backups. Agree on retention duration, secure backups and deletion
  procedures before real employee data.
- The preview has no automatic data retention purge yet. **Do not use with
  real employee selfies** until retention and privacy consent are implemented.
- No face recognition, identity verification, hardware attestation, or anti-GPS
  spoofing is claimed.

## Deployment
Wait for a green GitHub Actions run matching the final `metrotech-dev` HEAD.
The VM deployment helper checks disk, backs up HRM PostgreSQL, tags last-good
image, pulls the exact commit image and updates ONLY the HRM web container.
That container's existing entrypoint applies the additive migration before
the app starts. Do not deploy while storage is low (< 2 GB free).

```bash
cd /opt/metrotech-hrm &&
git pull --ff-only origin metrotech-dev &&
bash metrotech/deploy/upgrade-dev.sh
```

## One-batch smoke test (feature flag OFF)
1. Confirm **Employee Directory → Actions → Edit** for a non-superuser
   employee. Owner/superuser profiles remain protected.
2. Edit a dummy employee's Assigned Shift; revisit profile, shift displayed.
3. Attendance displays new staged capture section but shows **disabled** until
   geofence config and explicit feature flag are enabled.
4. Preflight camera/GPS and PWA install continue to work.
5. Timesheets still show weekly read-only Horilla activity summaries and
   Owner sees Staged Punch Review (empty if no sessions).
6. `docker exec metrotech-hrm-dev-web-1 python manage.py showmigrations metrotech_punch`
   must show `[X] 0001_initial`.
7. `GET /health/` 200, legacy `/attendance/` and `/payroll/` 403.
8. WMS, Beszel, Akamai Alarm containers and HRM Redis/Postgres stay healthy.

## Staged dummy workflow (NOT YET authorized to activate)
Once the office geofence, dummy actor, and retention policy are approved:
Clock In → second Clock In rejected → Clock Out → duplicate Clock Out
rejected → private evidence accessible only to its employee/Owner →
Owner Accept/Reject exactly once → Timesheets Horilla hours unchanged.
