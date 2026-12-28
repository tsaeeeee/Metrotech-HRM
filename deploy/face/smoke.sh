#!/bin/bash
set -euo pipefail
docker build --progress=plain -t hrm-face:smoke deploy/face
id=$(docker run -d --read-only --cap-drop ALL --memory=768m --cpus=1 -p 127.0.0.1::8090 hrm-face:smoke)
trap 'docker logs "$id"; docker rm -f "$id" >/dev/null' EXIT
url="http://$(docker port "$id" 8090/tcp | head -1)"
curl -fsS --retry 10 --retry-connrefused "$url/health"
code=$(curl -sS -o /dev/null -w '%{http_code}' -H 'X-Poses: CLCRCLC' -F 'frame0=@/dev/null' "$url/verify")
test "$code" = 422
