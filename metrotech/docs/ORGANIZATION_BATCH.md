# Metrotech HRM — Organization + Faster Dev Delivery

## User-visible batch
- **Organization** sidebar entry (Owner/System Admin only).
- **Companies**: list, create, edit core legal entity/location fields.
- **Departments**: list, create, edit, select one or more companies.
- **Job Positions**: list, create, edit, assign department and companies.
- Consistent English UI matching existing navy employee management forms.
- Validates organization membership and duplicate names/assignments.
- Prevents unassigning companies from departments/positions still referenced by
  existing employees and prevents moving occupied positions between departments.
- No delete buttons, account provisioning, payroll writes, or schema changes.
- Existing Employee Add/Edit uses the updated Horilla organization choices.

## Delivery
- GitHub workflow automatically runs on push to `metrotech-dev` and publishes
  `ghcr.io/tsaeeeee/metrotech-hrm:sha-<commit>` only after all tests pass.
- Wait for the green GitHub Actions workflow; no manual **Run workflow** click.
- On the shared dev VM, run the following once:
  `cd /opt/metrotech-hrm && git pull --ff-only origin metrotech-dev && bash metrotech/deploy/upgrade-dev.sh`
- The helper checks disk capacity, pulls the SHA-tagged image using a temporary
  credential directory, backs up the HRM database and environment, saves the
  previous image, recreates only the HRM web container, and checks health/HTTPS.
- WMS, Beszel, Akamai Alarm, Redis, and PostgreSQL containers are not recreated.

## Manual smoke test
1. Log in as Owner and open `/metrotech/organization/`; the existing
   PT Metro Tech Indonesia, Service Operations and Field Tech records appear.
2. Create a **dummy** department associated with PT Metro Tech Indonesia.
3. Create a **dummy** job position belonging to that department and company.
4. Edit the dummy job position name and confirm it persists.
5. Open Add Employee and verify the new department/position are options.
6. Attempt a mismatched department/company selection; it must be rejected.
7. Confirm `/metrotech/employees/3/` still works and its account is not
   activated as a side effect.
8. Verify Employee and HR-only users cannot open Organization URLs (403).
9. Confirm health is 200, legacy payroll is 403, and unrelated containers
   are running normally.

## Boundaries
- Dev only. Do not enter actual personnel/payroll records before HR role audit.
- Real HR company-scoped permissions still require dedicated integration tests.
- The Organization UI is intentionally superuser-only; granular HR permissions
  can be introduced after auditing the upstream Horilla permission model.
- Deleting organization records is not enabled.
