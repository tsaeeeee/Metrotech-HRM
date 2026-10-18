#!/usr/bin/env bash
# Metrotech HRM: upgrade only the dev web service after automatic CI turns green.
set -Eeuo pipefail
umask 077
cd /opt/metrotech-hrm

echo "=== METROTECH HRM · DEV UPGRADE ==="
git pull --ff-only origin metrotech-dev
SHA="$(git rev-parse HEAD)"
IMAGE="ghcr.io/tsaeeeee/metrotech-hrm:sha-$SHA"
echo "Target image: $IMAGE"

FREE_KB="$(df -Pk / | awk 'NR == 2 {print $4}')"
if [ "$FREE_KB" -lt 2097152 ]; then
  echo "ABORT: fewer than 2 GB free on /. Free storage before deployment." >&2
  exit 1
fi

if ! docker image inspect "$IMAGE" >/dev/null 2>&1; then
  AUTHDIR="$(mktemp -d)"
  chmod 700 "$AUTHDIR"
  cleanup_auth() {
    docker --config "$AUTHDIR" logout ghcr.io >/dev/null 2>&1 || true
    rm -rf -- "$AUTHDIR"
  }
  trap cleanup_auth EXIT
  read -r -s -p "GitHub PAT (read:packages): " GHCR_TOKEN
  echo
  printf '%s' "$GHCR_TOKEN" | docker --config "$AUTHDIR" login ghcr.io \
    -u tsaeeeee --password-stdin
  unset GHCR_TOKEN
  # CI typically needs several minutes after git push to publish the SHA
  # image. Wait here instead of asking the operator to retry the deploy.
  PULLED=0
  for attempt in $(seq 1 24); do
    echo "Image availability check $attempt/24..."
    if docker --config "$AUTHDIR" pull "$IMAGE"; then
      PULLED=1
      break
    fi
    if [ "$attempt" -lt 24 ]; then
      echo "Image not published yet; waiting 20 seconds (CI must be green)."
      sleep 20
    fi
  done
  if [ "$PULLED" -ne 1 ]; then
    echo "ABORT: image unavailable after waiting. Verify Actions completed green." >&2
    exit 1
  fi
  docker image inspect "$IMAGE" >/dev/null
  cleanup_auth
  trap - EXIT
fi

dc() {
  docker compose --env-file .env.metrotech -p metrotech-hrm-dev \
    -f docker-compose.yml \
    -f metrotech/deploy/compose.dev.yml \
    -f metrotech/deploy/compose.pull.yml "$@"
}

# Back up the actual web database, including after an isolated clean-DB switch.
# Parse only a sanitized variable from the HRM env; never source/eval secrets.
DB_NAME="$(python3 - <<'PY'
from pathlib import Path
import re
lines = Path(".env.metrotech").read_text().splitlines()
db = next((line.partition("=")[2].strip() for line in reversed(lines)
           if line.startswith("METROTECH_HRM_DB_NAME=")), "horilla_db")
if not re.fullmatch(r"[a-z][a-z0-9_]{2,62}", db):
    raise SystemExit("Unsafe HRM database name")
print(db)
PY
)"
BACKUP="$HOME/metrotech-backups/hrm/upgrade-$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BACKUP"
cp -p .env.metrotech "$BACKUP/.env.metrotech"
echo "Backing up dev HRM database: $DB_NAME"
docker exec -e TARGET_DB="$DB_NAME" metrotech-hrm-dev-db-1 sh -lc \
  'pg_dump -U "$POSTGRES_USER" -d "$TARGET_DB" -Fc' > "$BACKUP/horilla.dump"
test -s "$BACKUP/horilla.dump"
docker exec -i metrotech-hrm-dev-db-1 pg_restore --list \
  < "$BACKUP/horilla.dump" >/dev/null
echo "Database backup verified."

OLD_IMAGE="$(docker inspect metrotech-hrm-dev-web-1 --format '{{.Image}}')"
docker image tag "$OLD_IMAGE" metrotech-hrm:rollback-last-good

if grep -q '^METROTECH_HRM_IMAGE=' .env.metrotech; then
  sed -i "s|^METROTECH_HRM_IMAGE=.*|METROTECH_HRM_IMAGE=$IMAGE|" .env.metrotech
else
  printf '\nMETROTECH_HRM_IMAGE=%s\n' "$IMAGE" >> .env.metrotech
fi
chmod 600 .env.metrotech

dc config --quiet
TARGET="$(dc config --format json | python3 -c 'import json,sys; print(json.load(sys.stdin)["services"]["web"]["image"])')"
if [ "$TARGET" != "$IMAGE" ]; then
  echo "ABORT: wrong Compose target image: $TARGET" >&2
  exit 1
fi

echo "Recreating HRM web only..."
dc up -d --no-build --pull never --no-deps --force-recreate web
HEALTH="starting"
for i in $(seq 1 24); do
  HEALTH="$(docker inspect metrotech-hrm-dev-web-1 \
    --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}')"
  echo "Check $i/24: $HEALTH"
  [ "$HEALTH" = "healthy" ] && break
  [ "$HEALTH" = "unhealthy" ] && break
  sleep 10
done

docker inspect metrotech-hrm-dev-web-1 \
  --format 'IMAGE={{.Config.Image}} HEALTH={{.State.Health.Status}}'
if [ "$HEALTH" != "healthy" ]; then
  echo "HRM is not healthy. Stop and inspect logs; rollback image: metrotech-hrm:rollback-last-good" >&2
  exit 1
fi
curl -fsS --max-time 12 https://hrm.metrotech.tech/health/ >/dev/null
echo "SUCCESS: HEALTHY + HTTPS 200"
echo "Open https://hrm.metrotech.tech/metrotech/organization/"
df -h /
