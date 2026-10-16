# Metrotech HRM — Multi-Worksite & Evidence Retention Batch

## Shipped functionality
- Owner-only **Worksites** navigation and inventory, Add/Edit page, company,
  approved GPS coordinates, 25–2,000m radius, enabled/disabled state.
- Owner explicitly assigns eligible employees **from the same company**;
  the site list is not automatically accessible to every employee.
- A worksite's company, GPS center and radius are immutable after creation.
  Create a new worksite if a boundary changes, leaving historical captures
  linked to the original worksite. Do not edit actual location details
  without the owner's approval.
- Open staged punch sessions block removing their assigned employee and
  deactivating the site. Browser can select only active authorized sites.
- Server enforces employee account, active employee, company, assigned
  work shift, authorized worksite, valid selfie, GPS accuracy, geofence,
  and best-effort photo/GPS timestamp freshness. Worksite is stored with
  staged Clock In and Clock Out (two optional FKs).
- Existing Horilla attendance/overtime/payroll tables are not written or
  modified. No automatic timesheet synchronization.
- Existing office env var geofence remains a backwards-compatible
  preflight-only fallback when an authorized Worksite is not chosen;
  **staged punch writes never use that global fallback**.
- Owner private evidence review and per-employee staged capture history are
  retained. Selfies remain encrypted in PostgreSQL, never public /media/.

## Activation safety gate (OFF by default)
This patch does not enable staged capture. ALL three conditions must hold:
- `METROTECH_PUNCH_ENABLED=1` in `.env.metrotech`
- `METROTECH_PUNCH_PRIVACY_APPROVED=1` (owner-authorized review and policy)
- `METROTECH_PUNCH_RETENTION_DAYS` is an integer between 7 and 90
AND a valid active employee account must have an assigned shift and
approved Worksite. Do not set these flags merely for testing the UI.

Browser-provided GPS and camera data can be forged, even with age checks.
Location checks are not identity proof, payroll-grade attendance evidence,
or antifraud hardware attestation. Real employee photos must not be used in
the development environment until consent, storage, retention, access, HR
roles, and site exceptions have been formally reviewed.

## Controlled evidence cleanup
No automatic deletion cron/scheduler has been enabled. A manual management
command is available for privacy-policy testing and future scheduled use:

```bash
docker exec metrotech-hrm-dev-web-1 python manage.py purge_staged_evidence --days 30
```

That command is a **read-only DRY RUN**, listing the number of reviewed,
completed staged sessions whose `reviewed_at` is older than 30 days and
whose ciphertext remains.

The mutating variant is intentionally not part of the routine smoke test.
Only after approval and a reviewed backup/retention policy:
```bash
docker exec metrotech-hrm-dev-web-1 python manage.py purge_staged_evidence --days 30 --apply --confirm-staged-evidence
```

The mutating variant clears encrypted photo fields for reviewed closed
sessions only, while preserving punch metadata and Horilla records.
This is NOT a guarantee of forensic secure erasure from PostgreSQL WAL,
backups, snapshots or replicas; separate policies must cover those copies.
Encrypted selfie's lifecycle must also consider SECRET_KEY rotation.

## Deployment and migration
- GitHub Actions `metrotech-dev` must be GREEN at current HEAD, including
  Django tests and `makemigrations --check --dry-run metrotech_punch`.
- On VM, once:
```bash
cd /opt/metrotech-hrm && git pull --ff-only origin metrotech-dev && bash metrotech/deploy/upgrade-dev.sh
```
- Existing upgrade script backs up HRM and recreates only its web container.
  Database startup applies an additive `metrotech_punch.0002_worksite`.
  Do not delete other project volumes or rebuild Horilla on the 2GB VM.

## Suggested batch smoke test — capture stays OFF
1. Owner sees **Worksites** in sidebar; non-owner sees 403 at direct URL.
2. Add a **dummy worksite** with owner-approved office/site coordinates,
   matching company and a radius (e.g. 250m), with `is_active=False`.
3. Edit site and assign a **dummy employee from the same company**.
4. Verify employee from another company cannot be added to Worksite.
5. Confirm worksite coordinates/company/radius are immutable after creation.
6. Enable the **dummy Worksite** in the UI (not staged capture).
7. Employee sees only their authorized active Worksite in Attendance.
8. Camera, Retake, GPS accuracy and **preflight** still work with the
   selected authorized Worksite and fail outside the geofence.
9. Staged Record Clock In/Out remains disabled until explicit policy gate.
10. Owner Timesheets review remains available, Horilla rows unchanged.
11. `showmigrations metrotech_punch` displays `[X] 0001_initial` AND
    `[X] 0002_worksite`.
12. Manual `purge_staged_evidence --days 30` reports DRY RUN and leaves
    data unchanged. Never run `--apply` during smoke testing.
13. HRM health 200, legacy routes 403, WMS/Beszel/Akamai Alarm untouched.

## Next production-readiness work
- Set owner-approved privacy retention including audit/backup deletion,
  formal notice/consent and mobile location policy.
- Provision a disposable, active, least-privilege employee QA account.
- End-to-end test staged punch, cross-company grants, evidence access,
  concurrency, Owner review and zero Horilla overtime changes.
- Implement actual Horilla attendance sync only after upstream shift,
  overnight, overtime, corrections and authorization review. No production
  employee activity should be tested in this preview yet.
