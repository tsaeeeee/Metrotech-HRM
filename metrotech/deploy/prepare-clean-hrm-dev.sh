#!/usr/bin/env bash
# HRM DEV only: new isolated PostgreSQL database, preserving the old database.
# Default is inspection, NOT a destructive reset. Never touches WMS/EMS/etc.
set -Eeuo pipefail
umask 077
cd /opt/metrotech-hrm

mode="${1:-}"
if [[ -z "$mode" ]]; then mode="--inspect"; fi
if [[ "$mode" != "--inspect" && "$mode" != "--apply" ]]; then
  echo "Usage: bash metrotech/deploy/prepare-clean-hrm-dev.sh [--inspect|--apply]" >&2
  exit 2
fi
if [[ ! -f .env.metrotech ]]; then
  echo "Missing HRM-specific .env.metrotech" >&2; exit 1
fi
CURRENT_DB="$(python3 - <<'PY'
from pathlib import Path
import re
db = next((v.partition("=")[2].strip()
           for v in reversed(Path(".env.metrotech").read_text().splitlines())
           if v.startswith("METROTECH_HRM_DB_NAME=")), "horilla_db")
if not re.fullmatch(r"[a-z][a-z0-9_]{2,62}", db):
    raise SystemExit("Unsafe database name")
print(db)
PY
)"
echo "=== METROTECH HRM · ISOLATED CLEAN DATABASE ==="
echo "Current HRM DB: $CURRENT_DB"
echo "Existing database will be RETAINED for rollback."
echo "No other application/container/volume is targeted."
docker inspect metrotech-hrm-dev-web-1 --format 'Web={{.State.Health.Status}}'
docker inspect metrotech-hrm-dev-db-1 --format 'Postgres={{.State.Status}}'
df -h /
if [[ "$mode" == "--inspect" ]]; then
  echo "READ ONLY. --apply requires a dedicated maintenance window and Owner approval."
  exit 0
fi
free_kb="$(df -Pk / | awk 'NR==2 {print $4}')"
if (( free_kb < 4194304 )); then
  echo "ABORT: 4 GiB disk headroom required for backup + clean database." >&2; exit 1
fi
echo "WARNING: This switches ONLY HRM to an EMPTY database, removing all old"
echo "staff/timesheet records from the HRM UI and invalidating old logins."
read -r -p "Type SWITCH-HRM-DEV-DATABASE to continue: " confirmation
if [[ "$confirmation" != "SWITCH-HRM-DEV-DATABASE" ]]; then
  echo "Cancelled without changes."; exit 1
fi

backup="$HOME/metrotech-backups/hrm/pre-clean-$(date -u +%Y%m%dT%H%M%SZ)"
mkdir -p "$backup"
cp -p .env.metrotech "$backup/.env.metrotech.before"
docker exec -e TARGET_DB="$CURRENT_DB" metrotech-hrm-dev-db-1 sh -lc \
  'pg_dump -U "$POSTGRES_USER" -d "$TARGET_DB" -Fc' > "$backup/hrm-before.dump"
test -s "$backup/hrm-before.dump"
docker exec -i metrotech-hrm-dev-db-1 pg_restore --list \
  < "$backup/hrm-before.dump" >/dev/null
echo "Backup verified (private path): $backup"

NEW_DB="metrotech_hrm_clean_$(date -u +%Y%m%d%H%M%S)"
if [[ ! "$NEW_DB" =~ ^[a-z][a-z0-9_]{2,62}$ ]]; then exit 1; fi
docker exec -e TARGET_DB="$NEW_DB" metrotech-hrm-dev-db-1 sh -lc \
  'createdb -U "$POSTGRES_USER" "$TARGET_DB"'
python3 - "$NEW_DB" <<'PY'
from pathlib import Path
import sys
path = Path(".env.metrotech")
new_name = sys.argv[1]
lines = [line for line in path.read_text().splitlines()
         if not line.startswith("METROTECH_HRM_DB_NAME=")]
lines.append("METROTECH_HRM_DB_NAME=" + new_name)
path.write_text("\n".join(lines) + "\n")
path.chmod(0o600)
PY
echo "HRM only: switch to new database $NEW_DB"
if ! bash metrotech/deploy/upgrade-dev.sh; then
  echo "UPGRADE FAILED. Do not create users. The old env is backed up at:"
  echo "$backup/.env.metrotech.before"
  echo "Restore that HRM-only env and redeploy its previous SHA; don't touch other apps."
  exit 1
fi

echo "New HRM database is empty, migrations have been initialized."
echo "Create a fresh Owner account interactively (keep credentials private)."
read -r -p "Owner login username [tsabitimanadi]: " OWNER
OWNER="${OWNER:-tsabitimanadi}"
if [[ ! "$OWNER" =~ ^[A-Za-z0-9_.@+-]{3,150}$ ]]; then
  echo "Invalid username. Run createsuperuser separately."; exit 1
fi
docker exec -it metrotech-hrm-dev-web-1 \
  python manage.py createsuperuser --username "$OWNER"

echo "Clean HRM ready for Owner organization setup. Original DB retained: $CURRENT_DB"
echo "Privacy safeguards and staged punch OFF remain in effect."
