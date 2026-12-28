#!/usr/bin/env bash
# One-account trial on the existing Dev 1 pilot. No schema or profile writes.
set -euo pipefail
fail() { echo "STOP - $*" >&2; exit 1; }
[[ $(hostname -s) == metrotech-dev ]] || fail 'Dev 1 only'
cd /opt/metrotech-hrm-v1
rev=${1:?Pass the trial commit}
email=${2:?Pass the participant work email}
[[ $rev =~ ^[0-9a-f]{40}$ && $(git rev-parse FETCH_HEAD) == "$rev" ]] || fail 'Unexpected version'
app=metrotech-hrm-v1
sudo -v
hrm_docker() { sudo -n docker -H unix:///var/run/docker.sock "$@"; }
hrm_health() {
    hrm_docker exec "$app" php -r '
        exit(getenv("HRM_FACE_PILOT")==="true" &&
          is_file("/app/public/assets/face-vendor/face_landmarker.task") &&
          @file_get_contents("http://face:8090/health")==="ok" ? 0 : 1);'
}
hrm_health || fail 'Check the existing pilot and face service'
# Require a unique, active employee and a matching account, never just a display name.
account=$(hrm_docker exec -i -e TRIAL_EMAIL="$email" "$app" php <<'PHP'
<?php
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$email = getenv('TRIAL_EMAIL');
if (!$app->environment('local') || !filter_var($email, FILTER_VALIDATE_EMAIL)) exit(1);
$person = App\Models\Employee::where('work_email',$email)->where('is_active',true)->sole();
$user = $person->user;
if (!$user?->is_active || $user->email !== $email || !in_array($user->role,['employee','team_lead'],true)) exit(1);
if (Illuminate\Support\Facades\DB::table('employee_face_profiles')
    ->where(fn ($q) => $q->where('employee_id','!=',$person->id)->orWhere('user_id','!=',$user->id))->exists()) exit(1);
echo $person->id.':'.$user->id;
PHP
) || fail 'Account mismatch or a different employee has the pilot'
[[ $account =~ ^[1-9][0-9]*:[1-9][0-9]*$ ]] || fail 'Invalid pilot account'
echo 'Single trial account verified'

previous=$(hrm_docker inspect -f '{{.Image}}' "$app")
backup="$app:before-trial-$(date +%Y%m%d%H%M%S)"
candidate="$app:trial-${rev:0:12}"
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
# Avoid replacing unrelated backend changes or building with secrets and live storage.
for file in app/Domain/Attendance/FacePilot.php app/Http/Controllers/FacePilotController.php \
            routes/web.php config/attendance.php resources/views/attendance/index.blade.php \
            resources/views/people/employees/form.blade.php; do
    git show "$rev^:$file" >"$work/expected"
    hrm_docker exec "$app" cat "/app/$file" | cmp -s - "$work/expected" || fail "Unexpected live version of $file"
done
mkdir "$work/src"
git archive "$rev" app/Domain/Attendance/FacePilot.php app/Http/Controllers/FacePilotController.php \
    routes/web.php config/attendance.php public/assets/{attendance-capture.js,face-pilot.js,face-guide.css} \
    resources/views/{access/profile,attendance/capture,attendance/index,people/employees/form}.blade.php |
    tar -x -C "$work/src"
hrm_docker tag "$previous" "$backup"
echo "Rollback image = $backup"
printf 'FROM %s\nCOPY . /app/\n' "$backup" |
    hrm_docker build --pull=false -t "$candidate" -f - "$work/src"
hrm_docker run --rm --network none -e APP_ENV=testing -e CACHE_STORE=array -e SESSION_DRIVER=array --entrypoint sh "$candidate" -ec '
    for file in app/Domain/Attendance/FacePilot.php app/Http/Controllers/FacePilotController.php routes/web.php config/attendance.php; do
        php -l "$file"
    done
    php artisan route:list --path=my/face | grep face.trial
    php artisan view:cache
'
[[ $(hrm_docker inspect -f '{{.Image}}' "$app") == "$previous" ]] || fail 'Live image changed'
switch_hrm_app() {
    printf 'services:\n  app:\n    image: %s\n    environment:\n      HRM_FACE_TRIAL_ACCOUNT: "%s"\n' "$1" "$2" |
        hrm_docker compose -f compose.v1.yml -f - --profile face up -d --no-build --no-deps \
          --force-recreate --wait --wait-timeout 90 app &&
    hrm_docker exec "$app" php artisan view:clear && hrm_health
}
if switch_hrm_app "$candidate" "$account" &&
    hrm_docker exec "$app" php -r '
      require "vendor/autoload.php";
      $app = require "bootstrap/app.php";
      $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
      $person = App\Models\Employee::findOrFail(explode(":",getenv("HRM_FACE_TRIAL_ACCOUNT"))[0]);
      exit(App\Domain\Attendance\FacePilot::trialAccount($person) && $app["router"]->has("face.trial") ? 0 : 1);' &&
    curl -fsS --max-time 10 'http://127.0.0.1:18091/assets/face-pilot.js?v=4' |
      cmp - "$work/src/public/assets/face-pilot.js"
then
    echo "HRM FACE TRIAL OK - ${rev:0:12}. Profile unchanged. HR can reset and authorize."
else
    echo 'Health check failed. Rolling back the application.'
    switch_hrm_app "$backup" "" || fail "Rollback failed. Inspect $backup"
    fail 'Previous image restored'
fi
