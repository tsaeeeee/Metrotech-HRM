#!/usr/bin/env bash
# Exercise the same PHP stdin entrypoint used by docker exec, with synthetic SQLite records.
set -euo pipefail
db=$(mktemp)
trap 'rm -f "$db"' EXIT
export APP_ENV=local APP_DEBUG=false DB_CONNECTION=sqlite DB_DATABASE="$db" DB_URL=''
export HRM_FACE_PILOT=true HRM_FACE_TRIAL_ACCOUNT=21:32 CACHE_STORE=array
php <<'PHP'
<?php
$p = new PDO("sqlite:".getenv("DB_DATABASE"));
$p->exec("CREATE TABLE employees (id INTEGER, user_id INTEGER, is_active INTEGER, work_email TEXT);
    CREATE TABLE users (id INTEGER, is_active INTEGER, role TEXT, email TEXT);
    CREATE TABLE employee_face_profiles (employee_id INTEGER, user_id INTEGER, enrolled_at TEXT);
    INSERT INTO employees VALUES (21,32,1,'pilot@example.test');
    INSERT INTO users VALUES (32,1,'employee','pilot@example.test');
    INSERT INTO employee_face_profiles VALUES (21,32,'2026-12-28');");
PHP
check() {
    { printf 'Incidental CLI output'; php -d display_errors=stderr <deploy/face/check-trial.php; } |
        grep -Fx HRM_TRIAL_VERIFIED >/dev/null
}
check
if HRM_FACE_TRIAL_ACCOUNT=21:33 check; then exit 1; fi
if HRM_FACE_TRIAL_ACCOUNT=invalid check; then exit 1; fi
if HRM_FACE_PILOT=false check; then exit 1; fi
fixture() {
    php -r '(new PDO("sqlite:".getenv("DB_DATABASE")))->exec($argv[1]);' "$1"
}
fixture "UPDATE users SET is_active=0"
if check; then exit 1; fi
fixture "UPDATE users SET is_active=1; UPDATE employee_face_profiles SET enrolled_at=NULL"
if check; then exit 1; fi
fixture "UPDATE employee_face_profiles SET enrolled_at='2026-12-28'; INSERT INTO employee_face_profiles VALUES (1,2,NULL)"
if check; then exit 1; fi
echo 'Pilot preflight checks passed'
