#!/bin/bash
# Run on the existing Dev 1 app after the standard (photo-compatible) deployment.
set -euo pipefail
cd "$(dirname "$0")/../.."
[[ $(hostname -s) == metrotech-dev && -s database/database.sqlite && -s .env ]] || exit 1
dc=(docker compose -f compose.v1.yml --profile face)
case "${1:-}" in
on)
    bash deploy/face/assets.sh storage/face-vendor
    chmod 600 .env
    "${dc[@]}" build face
    "${dc[@]}" up -d --no-deps face
    "${dc[@]}" exec -T face ./verify --test
    if ! grep -Eq '^HRM_FACE_KEY=.{44}$' .env; then
        if grep -q '^HRM_FACE_KEY=' .env; then echo "Check the existing face key, refusing to replace it."; exit 1; fi
        printf '\nHRM_FACE_KEY=%s\n' "$(openssl rand -base64 32)" >>.env
    fi
    flag=true
    ;;
off)
    flag=false
    ;;
*) echo 'Use on or off'; exit 2 ;;
esac
set_flag() {
    if grep -q '^HRM_FACE_PILOT=' .env; then
        sed -i "s/^HRM_FACE_PILOT=.*/HRM_FACE_PILOT=$1/" .env
    else
        printf '\nHRM_FACE_PILOT=%s\n' "$1" >>.env
    fi
}
set_flag "$flag"
trap 'set_flag false; "${dc[@]}" up -d --no-deps --force-recreate app' ERR
"${dc[@]}" up -d --no-deps --force-recreate --wait --wait-timeout 90 app
if [[ $flag == true ]]; then
    "${dc[@]}" exec -T app php -r 'exit(@file_get_contents("http://face:8090/health") === "ok" && file_exists("public/assets/face-vendor/vision.js") ? 0 : 1);'
else
    "${dc[@]}" stop face
fi
trap - ERR
echo "HRM face pilot = $flag"
