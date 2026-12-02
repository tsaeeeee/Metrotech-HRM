#!/usr/bin/env bash
set -Eeuo pipefail
cd "$(dirname "$0")/.."
if [[ "${1:-}" != '--execute' || "$#" != 1 ]]; then
  echo 'Usage: bash deploy/demo-reset.sh --execute' >&2
  echo 'Backs up HRM, preserves all HR/Admin accounts, and replaces other data with the October 2026 demo.' >&2
  exit 1
fi
if [[ "$(git branch --show-current)" != 'feature/hrm-v1-foundation' ]]; then
  echo 'Use feature/hrm-v1-foundation.' >&2
  exit 1
fi
compose=(docker compose -f compose.v1.yml)
# Validate the candidate before interrupting the running application.
"${compose[@]}" build --pull app
docker run --rm --network none --entrypoint php metrotech-hrm-v1:dev /usr/local/bin/hrm-php-security-check.php
"${compose[@]}" run --rm --no-deps -T app php artisan hrm:demo-reset
trap 'echo "Demo reset stopped. Keep HRM in maintenance until the error is resolved. Existing backup is under storage/backups/demo-reset-*." >&2' ERR
# Stop consumers and HTTP requests so no stale work can race the reset transaction.
"${compose[@]}" stop payroll-worker calendar-scheduler
"${compose[@]}" exec -T app php artisan down
"${compose[@]}" stop app
"${compose[@]}" run --rm --no-deps -T app php artisan hrm:demo-reset --execute
"${compose[@]}" run --rm --no-deps -T app php artisan config:clear
"${compose[@]}" run --rm --no-deps -T app php artisan view:cache
"${compose[@]}" up -d --no-build --no-deps --force-recreate app
"${compose[@]}" exec -T app php artisan up
"${compose[@]}" exec -T app php -r '
$context = stream_context_create(["http" => ["timeout" => 3]]);
for ($attempt=0;$attempt<10;$attempt++) {
    if (@file_get_contents("http://127.0.0.1:8000/up",false,$context)!==false) { echo "HTTP health check passed.\n"; exit(0); }
    usleep(500000);
}
fwrite(STDERR,"HTTP health check failed.\n"); exit(1);
'
"${compose[@]}" up -d --no-build --force-recreate payroll-worker calendar-scheduler
trap - ERR
"${compose[@]}" ps app payroll-worker
echo 'October demo ready. Sign in again with your existing HR/Admin account or the new demo credentials printed above.'

