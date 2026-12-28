#!/bin/bash
set -euo pipefail
docker build --progress=plain -t hrm-face:smoke deploy/face
id=$(docker run -d --read-only --cap-drop ALL --memory=768m --cpus=1 -p 127.0.0.1::8090 hrm-face:smoke)
trap 'docker logs "$id"; docker rm -f "$id" >/dev/null' EXIT
url="http://$(docker port "$id" 8090/tcp | head -1)"
ready=false
for attempt in {1..25}; do
    if [[ $(curl -fs --max-time 2 "$url/health") == ok ]]; then ready=true; break; fi
    sleep 1
done
[[ $ready == true ]] || { echo 'Face service did not become ready'; exit 1; }
echo "Face service ready"
code=$(curl -sS -o /dev/null -w '%{http_code}' -H 'X-Poses: CLCRCLC' -F 'frame0=@/dev/null' "$url/verify")
[[ "$code" == 422 ]] || { echo "Unexpected HTTP $code"; exit 1; }
# Same multipart layout as Laravel, with a synthetic blank image in place of a person.
tmp=$(mktemp)
python3 -c 'import sys; sys.stdout.buffer.write(b"P6\n240 240\n255\n"+bytes([128])*240*240*3)' >"$tmp"
parts=()
for i in {0..6}; do parts+=(-F "frame$i=@$tmp"); done
code=$(curl -sS -o /dev/null -w '%{http_code}' -H 'X-Poses: CBCRRCC' "${parts[@]}" "$url/verify")
rm -f "$tmp"
[[ "$code" == 422 ]] || { echo "Unexpected HTTP $code"; exit 1; }
echo "Invalid and faceless submissions rejected"
