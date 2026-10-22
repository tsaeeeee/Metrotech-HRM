#!/usr/bin/env bash
set -Eeuo pipefail
cd "$(dirname "$0")/.."
if [[ "$(git branch --show-current)" != 'feature/hrm-v1-foundation' ]]; then
  echo 'Use feature/hrm-v1-foundation for this deployment.' >&2
  exit 1
fi
compose=(docker compose -f compose.v1.yml)
"${compose[@]}" exec -T app php artisan down
trap 'echo "Deployment stopped; maintenance remains enabled. Inspect the error before retrying." >&2' ERR
"${compose[@]}" exec -T app php <<'PHP'
<?php
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$connection = Illuminate\Support\Facades\DB::connection();
if ($connection->getDriverName() !== 'sqlite') {
    throw new RuntimeException('This backup procedure requires SQLite.');
}
umask(0077);
$directory = storage_path('backups');
if (!is_dir($directory) && !mkdir($directory, 0700, true)) {
    throw new RuntimeException('Cannot create backup directory.');
}
$target = $directory.'/before-batch34-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3)).'.sqlite';
$pdo = $connection->getPdo();
$pdo->exec('VACUUM INTO '.$pdo->quote($target));
chmod($target, 0600);
echo 'SQLite backup: '.$target.PHP_EOL;
PHP
"${compose[@]}" up -d --build --no-deps app
"${compose[@]}" exec -T app php artisan migrate --force
"${compose[@]}" exec -T app php artisan config:clear
"${compose[@]}" exec -T app php artisan view:cache
"${compose[@]}" exec -T app php artisan up
trap - ERR
"${compose[@]}" ps app
echo 'Batch 3 + 4 deployed. Run the role and PWA checks in docs/BATCH3_4_TIMESHEETS_LEAVE.md.'
