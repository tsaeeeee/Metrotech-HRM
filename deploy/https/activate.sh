#!/usr/bin/env bash
set -euo pipefail

DOMAIN="hrm.metrotech.tech"
EXPECTED_IP="43.133.134.106"
BASE="compose.v1.yml"
TLS="compose.https.yml"

cd "$(dirname "$0")/../.."

echo "=== CHECK DNS ==="
ips="$(getent ahostsv4 "$DOMAIN" | awk '{print $1}' | sort -u || true)"
printf 'Resolved A: %s\n' "$ips"
if [[ "$ips" != "$EXPECTED_IP" ]]; then
    echo "STOP: A record must point exclusively to $EXPECTED_IP; configure DNS or verify VM public IP first."
    exit 1
fi

echo "=== CHECK PORT CONFLICTS ==="
if ss -ltnH '( sport = :80 or sport = :443 )' | grep -q .; then
    echo "STOP: one or more of host TCP 80/443 are already bound."
    echo "Do not stop existing services; integrate into the existing reverse proxy instead."
    ss -ltn '( sport = :80 or sport = :443 )'
    exit 1
fi

if ! grep -Eq '(127\.0\.0\.1|0\.0\.0\.0):18091:8000' "$BASE"; then
    echo "STOP: unexpected HRM backend binding; inspect compose.v1.yml first."
    exit 1
fi

if [[ ! -s .env ]]; then
    echo "STOP: HRM .env missing. Aborting without creating secrets."
    exit 1
fi

echo "=== CHECK DOCKER COMPOSE ==="
docker compose -f "$BASE" -f "$TLS" config --quiet

echo "=== BACKUP LOCAL CONFIG AND DATABASE ==="
stamp="$(date +%Y%m%d-%H%M%S)"
cp -p "$BASE" "$BASE.backup-https-$stamp"
cp -p .env ".env.backup-https-$stamp"
chmod 600 ".env.backup-https-$stamp"

mkdir -p backups
chmod 700 backups
python3 - <<'PY'
import sqlite3
from datetime import datetime
from pathlib import Path

source = Path("database/database.sqlite")
if not source.is_file():
    raise SystemExit("STOP: No SQLite database was found.")
target = Path("backups") / ("hrm-https-" + datetime.now().strftime("%Y%m%d-%H%M%S") + ".sqlite")
src = sqlite3.connect(f"file:{source}?mode=ro", uri=True)
dst = sqlite3.connect(str(target))
try:
    src.backup(dst)
finally:
    src.close()
    dst.close()
target.chmod(0o600)
print("Database backup:", target)
PY

echo "=== SET SECURE APP CONFIGURATION ==="
python3 - <<'PY'
from pathlib import Path
compose = Path('compose.v1.yml')
value = compose.read_text().replace('0.0.0.0:18091:8000', '127.0.0.1:18091:8000')
if '127.0.0.1:18091:8000' not in value:
    raise SystemExit("STOP: backend binding not verified.")
compose.write_text(value)

path = Path('.env')
lines = path.read_text().splitlines()
settings = {
    "APP_URL": "https://hrm.metrotech.tech",
    "SESSION_SECURE_COOKIE": "true",
    "HRM_TRUST_PROXY": "true",
}
for key, val in settings.items():
    found = False
    for i, line in enumerate(lines):
        if line.startswith(key + "="):
            lines[i] = key + "=" + val
            found = True
    if not found:
        lines.append(key + "=" + val)
path.write_text("\n".join(lines) + "\n")
path.chmod(0o600)
print("APP_URL, Secure Cookie and trusted reverse proxy configured. APP_KEY unchanged.")
PY

echo "=== BUILD AND START HTTPS (NO MIGRATION) ==="
docker compose -f "$BASE" -f "$TLS" build app
docker compose -f "$BASE" -f "$TLS" up -d --no-build

echo "=== VERIFY HTTPS WITH VALID CERTIFICATE ==="
ready=0
for attempt in $(seq 1 18); do
    if curl --silent --show-error --fail --location \
      --max-time 10 \
      --resolve "$DOMAIN:443:127.0.0.1" \
      --output /dev/null "https://$DOMAIN/login"; then
        ready=1
        break
    fi
    sleep 5
done

docker compose -f "$BASE" -f "$TLS" ps
if [[ "$ready" -eq 1 ]]; then
    echo "HTTPS READY: https://$DOMAIN/login"
    echo "Confirm Tencent Cloud Security Group allows public TCP 80/443."
    echo "Old public :18091 endpoint is no longer published (backend is bound to 127.0.0.1)."
else
    echo "HTTPS NOT READY: review Caddy logs and Security Group; backend remains loopback-only."
    docker compose -f "$BASE" -f "$TLS" logs --tail=55 caddy
    exit 1
fi
