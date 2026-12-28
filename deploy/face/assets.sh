#!/bin/bash
set -euo pipefail
dest="$1"
mkdir -p "$dest/wasm"
base=https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.14
fetch() { curl --proto '=https' -fsSL --retry 3 --max-time 120 "$1" -o "$dest/$2"; }
fetch "$base/vision_bundle.mjs" vision.js
for file in vision_wasm_{internal,nosimd_internal}.{js,wasm}; do
    fetch "$base/wasm/$file" "wasm/$file"
done
fetch https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/face_landmarker.task face_landmarker.task
fetch https://raw.githubusercontent.com/google-ai-edge/mediapipe/v0.10.14/LICENSE LICENSE
grep -q FaceLandmarker "$dest/vision.js"
test "$(stat -c %s "$dest/face_landmarker.task")" -gt 1000000
