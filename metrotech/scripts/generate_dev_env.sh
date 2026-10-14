#!/usr/bin/env bash
# Generate POC-only secrets; must run in repository root after source import.
set -Eeuo pipefail
cd "$(git rev-parse --show-toplevel)"
[[ -f docker-compose.yml ]] || { echo "ERROR: import upstream first" >&2; exit 1; }
[[ ! -e .env.metrotech ]] || { echo "ERROR: .env.metrotech exists; refusing overwrite" >&2; exit 1; }
umask 077
python3 - <<'PY'
import secrets
from pathlib import Path
env = {
    "METROTECH_HRM_SECRET_KEY": secrets.token_urlsafe(64),
    "METROTECH_HRM_DB_PASSWORD": secrets.token_hex(24),
    "METROTECH_HRM_REDIS_PASSWORD": secrets.token_hex(24),
    "METROTECH_HRM_DB_INIT_PASSWORD": secrets.token_hex(24),
    "METROTECH_HRM_PORT": "18089",
    "METROTECH_HRM_HOSTS": "localhost,127.0.0.1",
    "METROTECH_HRM_CSRF": "http://localhost:18089",
}
Path(".env.metrotech").write_text(
    "".join(f"{key}={value}\n" for key, value in env.items()),
    encoding="utf-8"
)
PY
chmod 600 .env.metrotech
echo "Created .env.metrotech (secret values not printed)."
