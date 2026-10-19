# Metrotech HRM

Internal HR management platform for **PT Metro Tech Global**.

## Current status
**v1 independently authored foundation — documentation and workflow design only. Not deployed, and not ready for real employee data.**

This project is being rebuilt as a small, modular Laravel application with code authored specifically for Metrotech. The existing [Attendly](https://github.com/yogaarisp/attendly) installation on the Metrotech development VM is used only as a **functional reference and evaluation POC**, not as imported source. Upstream licensing is not sufficiently established for us to rely on copying its code.

### Branches
- `main`: minimal landing branch; preserve existing historical commits.
- `metrotech-dev`: **legacy Horilla** source and CI. **Do not deploy or merge it into v1**.
- `feature/hrm-v1-foundation`: independent Metrotech v1 architecture and product documentation. Source scaffolding will follow review.

Legacy GitHub Actions in `.github/workflows/build-hrm-dev.yml` target only the historical `metrotech-dev` branch and are **not** the build pipeline for v1.

### Agreed operational policies
- Organization: Department → Position → Employee; Teams and permissions are separate.
- Executive dashboard for authorized corporate oversight; payroll access is separately restricted.
- MS Team: assigned shift and worksite required; GPS geofence applies to Clock In and Clock Out.
- Mobile Team: location-flexible, but selfie and GPS mandatory for both punches; **minimum eight elapsed hours including breaks**.
- Early Clock Out is recorded and flagged, not blocked; overnight shifts supported.
- Weekly timesheet review and approval, then leave, payroll reports and payslips.
- Clean, consistent EMS/WMS-like Metrotech UI; no generic Attendly assets or source code.

### Documentation
- [Product specification](docs/PRODUCT_SPEC.md)
- [Architecture and schema](docs/ARCHITECTURE.md)
- [UI direction](docs/DESIGN_SYSTEM.md)
- [Implementation milestones and acceptance tests](docs/IMPLEMENTATION_PLAN.md)

## Safety and licensing
Never commit environment secrets, real employee selfies, GPS traces, salary data, payslips, SQLite data files, or backups.

Existing Attendly POC uses HTTP IP:port and PHP built-in server for evaluation only. It is **not** suitable for HR production. Use HTTPS, backed-up persistent storage, access controls, proper PHP serving, and privacy safeguards before any real use.

Software, libraries, icons and Metrotech brand assets must be imported with appropriate licenses/permissions. The user-owned application's licensing will be decided independently of upstream projects.
