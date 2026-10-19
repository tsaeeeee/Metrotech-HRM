#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/../.."
DOMAIN="hrm.metrotech.tech"
EXPECTED_IP="43.133.134.106"

printf '\n=== 1. Host IP (verify expected VM) ===\n'
hostname -I || true
printf 'EXPECTED PUBLIC IP FROM PREVIOUS VM DEPLOYMENT: %s\n' "$EXPECTED_IP"

printf '\n=== 2. Public DNS of %s ===\n' "$DOMAIN"
getent ahostsv4 "$DOMAIN" | awk '{print $1}' | sort -u || true
printf 'If empty or not equal to %s, configure DNS A record before deploying.\n' "$EXPECTED_IP"

printf '\n=== 3. Processes bound to TCP 80, 443, 18091 ===\n'
sudo ss -ltnp '( sport = :80 or sport = :443 or sport = :18091 )' || true

printf '\n=== 4. Docker published web ports ===\n'
docker ps --format 'table {{.Names}}\t{{.Ports}}' || true

printf '\n=== 5. Current app port mapping (must be 127.0.0.1) ===\n'
grep -n '18091' compose.v1.yml || true

printf '\n=== 6. Compose validation ===\n'
docker compose -f compose.v1.yml -f compose.https.yml config --quiet
printf 'Compose syntax OK. Nothing was changed or restarted.\n'
