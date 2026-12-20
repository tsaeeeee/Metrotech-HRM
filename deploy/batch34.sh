#!/usr/bin/env bash
set -Eeuo pipefail
cd "$(dirname "$0")/.."
case "$(git branch --show-current)" in
  main|feature/hrm-v1-foundation) ;;
  *) echo 'Use main (or the existing feature/hrm-v1-foundation deployment branch).' >&2; exit 1 ;;
esac
compose=(docker compose -f compose.v1.yml)
# Build and check the candidate before entering maintenance. --pull avoids stale base images.
"${compose[@]}" build --pull app
docker run --rm --network none --entrypoint php metrotech-hrm-v1:dev /usr/local/bin/hrm-php-security-check.php
"${compose[@]}" stop payroll-worker calendar-scheduler
"${compose[@]}" exec -T app php artisan down
trap 'echo "Deployment stopped. Inspect the error and the app maintenance/health status before retrying." >&2' ERR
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
"${compose[@]}" up -d --no-build --no-deps --force-recreate app
"${compose[@]}" exec -T app php /usr/local/bin/hrm-php-security-check.php
"${compose[@]}" exec -T app php artisan migrate --force
"${compose[@]}" exec -T app php artisan config:clear
"${compose[@]}" exec -T app php artisan view:cache
"${compose[@]}" exec -T app php artisan up
"${compose[@]}" exec -T app php -r '
$context = stream_context_create(["http" => ["timeout" => 3]]);
for ($attempt = 0; $attempt < 10; $attempt++) {
    if (@file_get_contents("http://127.0.0.1:8000/up", false, $context) !== false) {
        echo "HTTP health check passed.".PHP_EOL;
        exit(0);
    }
    usleep(500000);
}
fwrite(STDERR, "HTTP health check failed after deployment.".PHP_EOL);
exit(1);
'
"${compose[@]}" up -d --no-build --no-deps --force-recreate payroll-worker calendar-scheduler
trap - ERR
"${compose[@]}" ps app payroll-worker calendar-scheduler
echo 'HRM deployed with the patched PHP baseline. Run the role/flow checks in docs/HRM_FLOW_AND_SETUP.md and Payroll checks in docs/BATCH5_PAYROLL.md.'

