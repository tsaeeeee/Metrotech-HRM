#!/usr/bin/env bash
# One-account trial on the existing Dev 1 pilot. No schema or profile writes.
set -euo pipefail
fail() { echo "STOP - $*" >&2; exit 1; }
[[ $(hostname -s) == metrotech-dev ]] || fail 'Dev 1 only'
cd /opt/metrotech-hrm-v1
rev=${1:?Pass the trial commit}
base=7c655e5d79d5a1a8105427638eb45619c3f88c0b
git merge-base --is-ancestor "$base" "$rev" || fail 'Unexpected trial baseline'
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
# Keep the configured pair separate from PHP output and never print it.
account=$(hrm_docker exec "$app" printenv HRM_FACE_TRIAL_ACCOUNT) || fail 'Trial account missing in the running container'
[[ $account =~ ^[1-9][0-9]*:[1-9][0-9]*$ ]] || fail 'Malformed HRM_FACE_TRIAL_ACCOUNT'
verify_trial() {
    local current result
    current=$(hrm_docker exec "$app" printenv HRM_FACE_TRIAL_ACCOUNT) || return 1
    [[ $current == "$account" ]] || return 1
    result=$(git show "$rev:deploy/face/check-trial.php" |
        hrm_docker exec -i -w /app "$app" php -d display_errors=stderr |
        grep -Ex 'HRM_TRIAL_VERIFIED (EMPTY|PENDING|EXPIRED|ENROLLED)') || return 1
    [[ $result != *$'\n'* ]] || return 1
    pilot_state=${result#HRM_TRIAL_VERIFIED }
}
verify_trial || fail 'Pilot preflight failed. No containers replaced.'
echo "Trial account verified. Face profile = $pilot_state"

previous=$(hrm_docker inspect -f '{{.Image}}' "$app")
backup="$app:before-trial-$(date +%Y%m%d%H%M%S)"
candidate="$app:trial-${rev:0:12}"
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
# Avoid replacing unrelated backend changes or building with secrets and live storage.
mapfile -t runtime < <(git diff --name-only "$base" "$rev" -- app public/assets resources/views)
(( ${#runtime[@]} )) || fail 'Empty application patch'
for file in "${runtime[@]}"; do
    if ! git cat-file -e "$base:$file" 2>/dev/null; then
        [[ $file == public/assets/attendance-report.css ]] || fail "Unexpected new file $file"
        hrm_docker exec "$app" test ! -e "/app/$file" || fail "File already present: $file"
        continue
    fi
    git show "$base:$file" >"$work/expected"
    hrm_docker exec "$app" cat "/app/$file" | cmp -s - "$work/expected" || fail "Unexpected live version of $file"
done
mkdir "$work/src"
git archive "$rev" "${runtime[@]}" | tar -x -C "$work/src"
git archive "$rev" deploy/face | tar -x -C "$work"
face_id=$(hrm_docker compose -f compose.v1.yml --profile face ps -q face)
[[ -n $face_id ]] || fail 'Missing face container'
face_previous=$(hrm_docker inspect -f '{{.Image}}' "$face_id")
face_backup="metrotech-hrm-face:${backup#*:}"
face_candidate="metrotech-hrm-face:trial-${rev:0:12}"
hrm_docker tag "$face_previous" "$face_backup"
echo "Rollback face image = $face_backup"
hrm_docker build -t "$face_candidate" "$work/deploy/face"
hrm_docker run --rm --read-only --network none --memory=768m "$face_candidate" --test
hrm_docker tag "$previous" "$backup"
echo "Rollback image = $backup"
printf 'FROM %s\nCOPY . /app/\n' "$backup" |
    hrm_docker build --pull=false -t "$candidate" -f - "$work/src"
hrm_docker run --rm --network none -e APP_ENV=testing -e CACHE_STORE=array -e SESSION_DRIVER=array --entrypoint sh "$candidate" -ec '
    find app -type f -name "*.php" -exec php -l {} + >/dev/null
    php artisan route:list --path=my/face | grep face.trial
    php artisan view:cache
'
[[ $(hrm_docker inspect -f '{{.Image}}' "$app") == "$previous" ]] || fail 'Live image changed'
[[ $(hrm_docker compose -f compose.v1.yml --profile face ps -q face) == "$face_id" ]] || fail 'Face container changed'
verify_trial || fail 'Pilot changed during build. No containers replaced.'
switch_hrm_app() {
    printf 'services:\n  app:\n    image: %s\n    environment:\n      HRM_FACE_TRIAL_ACCOUNT: "%s"\n  face:\n    image: %s\n' "$1" "$account" "$2" |
        hrm_docker compose -f compose.v1.yml -f - --profile face up -d --no-build --no-deps \
          --force-recreate --wait --wait-timeout 90 face app &&
    hrm_docker exec "$app" php artisan view:clear && hrm_health
}
if switch_hrm_app "$candidate" "$face_candidate" &&
    verify_trial &&
    curl -fsS --max-time 10 'http://127.0.0.1:18091/assets/face-pilot.js?v=5' |
      cmp - "$work/src/public/assets/face-pilot.js"
then
    echo "HRM UPDATE OK - ${rev:0:12}. Face profile = $pilot_state"
    case "$pilot_state" in
        EMPTY) echo 'Photo attendance active. No enrollment or authorization created.' ;;
        PENDING) echo 'Photo attendance active. Registration is still open in My Profile.' ;;
        EXPIRED) echo 'Photo attendance active. Registration window expired.' ;;
        ENROLLED) echo 'Face verification active. Use Test Clock In.' ;;
    esac
else
    echo 'Health check failed. Rolling back the application and face service.'
    switch_hrm_app "$backup" "$face_backup" || fail "Rollback failed. Inspect $backup"
    fail 'Previous image restored'
fi
