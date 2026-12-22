# Metrotech HRM v1

Internal HR management platform for PT Metro Tech Global.

**Current guide:** [HRM setup and approval flow](docs/HRM_FLOW_AND_SETUP.md). The app includes employee access, attendance, leave, Payroll, personal calendar and dashboards. Weekly Timesheet submissions are retired; attendance exceptions use Attendance requests. Organization follows Division → Department → Position. Requests go directly to one assigned Team Leader or Group Leader for a final decision, including Payroll; Executive has read-only visibility and notifications. Missing Clock Out requests are approved by the assigned Team Lead; direct checkout is limited to eight hours after the scheduled shift end.

## Branch policy
- `main`: canonical, independently authored Metrotech Laravel HRM v1. New development and updates target this branch.
- `metrotech-dev`: historical Horilla implementation. Do not merge to or deploy as HRM v1.
- Existing deployments may still use `feature/hrm-v1-foundation`; the deployment script also accepts `main`. Pull future changes from `main`. The previous release branch `feature/hrm-leader-approvals-activation` remains available for existing deployment commands.

The separate Attendly instance deployed on the dev VM is a reference POC only. No Attendly source or demo records are imported. Laravel framework/starter files are from the official `laravel/laravel` 13.x skeleton (MIT); Metrotech source is private and proprietary.

## Delivered
- Email/password authentication and POST logout with CSRF and rate limiting.
- No self-registration; no hardcoded default admin password or default demo data.
- `hrm:admin` interactive bootstrap, minimum 12-character password.
- Four server-side role scopes: `executive`, `hr_admin`, `team_lead`, `employee`.
- HR/Admin create/edit/activate/archive Department, Position (linked to Department), and Worksite (coordinates, GPS radius/accuracy, timezone); Executive read-only.
- Master data edits are audit-logged. Team Lead and Employee cannot read the unscoped company master registry.
- HR/Admin manage Employee profiles (employee number, full name, work email, position/department, active status), create Teams with immutable MS/Mobile policies after first assignment, and transfer employees between teams with effective-dated membership history.
- Executive read-only; team and department **never automatically grant system privileges**.
- Creating an active Employee profile provisions an inactive employee account and queues a single-use, 24-hour activation link. User Access shows delivery status and lets HR renew invitations. The account becomes active after the recipient sets a password.
- HR/Executive dashboards show actual counts for Departments, Positions, Employees, Teams, Worksites, Shift Templates and scheduled Shifts.
- HR/Admin manage Shift Templates and per-employee roster assignments (MS worksite required; Mobile worksite-free and planned shift >= 8 hours); overnight shifts, UTC window snapshots, overlap rejection, cancellation/restoration history and limited read-only Executive views.
- Each role gets a separate dashboard endpoint, with other role routes returning HTTP 403.
- Original Metrotech logo/favicon referenced from the owned EMS design system; local CSS, no browser UI CDN.
- Automated auth/role unit and feature tests via GitHub Actions.
- Isolated app, payroll/notification worker and calendar scheduler services, SQLite mount, loopback-only app port `18091` (NOT the existing Attendly service on `18089`).

## Deploy on Metrotech Dev VM (after CI passes)

These steps create **a new directory**. The existing Attendly POC and Horilla stacks are untouched.

```bash
cd /opt
git clone --branch main https://github.com/tsaeeeee/Metrotech-HRM.git metrotech-hrm-v1
cd /opt/metrotech-hrm-v1
cp .env.example .env
chmod 600 .env
python3 - <<'PY'
from pathlib import Path
import secrets, base64
p = Path('.env')
key = 'base64:' + base64.b64encode(secrets.token_bytes(32)).decode()
rows = p.read_text().splitlines()
p.write_text('\n'.join(('APP_KEY='+key) if x.startswith('APP_KEY=') else x for x in rows)+'\n')
p.chmod(0o600)
print('APP_KEY created locally')
PY
touch database/database.sqlite
docker compose -f compose.v1.yml config --quiet
docker compose -f compose.v1.yml build app
docker compose -f compose.v1.yml run --rm --no-deps app php artisan migrate --force
docker compose -f compose.v1.yml run --rm --no-deps app php artisan hrm:admin
docker compose -f compose.v1.yml up -d --no-build app payroll-worker calendar-scheduler
docker compose -f compose.v1.yml ps
curl -I --max-time 10 http://127.0.0.1:18091/login
```

**Admin bootstrap:** `hrm:admin` prompts interactively for display name, email, password and confirmation. Do not share the password in chat or put it into shell history.

The Compose service is intentionally bound to `127.0.0.1:18091`; publish it through an HTTPS reverse proxy with access restrictions before remote/mobile testing. **Do not expose plain HTTP IP:port publicly to log in or store HR evidence.**

`php artisan serve` is strictly a development POC runtime, not a production web server. For actual production, use a suitable HTTP server with PHP-FPM, secure cookies, TLS, limits, monitoring and backups. Dependencies are currently resolved on installation; a reviewed `composer.lock` must be committed before production.

## Design and scope
- [Agreed product rules](docs/PRODUCT_SPEC.md)
- [Modular architecture](docs/ARCHITECTURE.md)
- [Metrotech UI direction](docs/DESIGN_SYSTEM.md)
- [Phased implementation](docs/IMPLEMENTATION_PLAN.md)
- [Scheduling & roster flow](docs/SCHEDULING.md)

## Security and sensitive data
Never commit real employee photos, GPS coordinates, salaries, backups or credentials. A security audit is still pending. Verify role permissions, the evidence retention policy, and backup recovery before production use.


## Updating a running v1 development VM

Preserve `.env`, `APP_KEY`, the SQLite database, and private storage. Review the [setup guide](docs/HRM_FLOW_AND_SETUP.md) and the successful CI run for the exact commit before deploying. For the existing Compose v1 stack with a running app, use the following from a shell with Docker access during an agreed maintenance window.

```bash
(
  set -euo pipefail
  cd /opt/metrotech-hrm-v1
  case "$(git branch --show-current)" in
    main|feature/hrm-v1-foundation) ;;
    *) echo "Check the deployment branch before updating." >&2; exit 1 ;;
  esac
  git status --short
  git diff --quiet HEAD --
  git fetch origin refs/heads/main
  git merge --ff-only FETCH_HEAD
  bash deploy/batch34.sh
  docker compose -f compose.v1.yml ps
  curl -fsS --max-time 15 -o /dev/null http://127.0.0.1:18091/up
)
```

The script builds the image, pauses workers, places the app in maintenance, backs up SQLite under `storage/backups/`, runs migrations and a health check, then restarts the worker and scheduler. Keep a separate recovery copy of the database, secrets and evidence. If the script fails, check maintenance mode and service health before retrying. For HTTPS, confirm which proxy serves this VM before applying any [proxy setup](docs/HTTPS_DEPLOYMENT.md).

## Historical development notes

Historical specifications, milestones, and UI notes remain in `docs/` for reference. For the current application and approval flows, use [HRM setup and approval flow](docs/HRM_FLOW_AND_SETUP.md).
