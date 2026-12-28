<?php

return [
    'face_pilot' => env('HRM_FACE_PILOT', false),
    'face_key' => env('HRM_FACE_KEY'),
    // Provisional pilot operating point, not a probability.
    'face_threshold' => (float) env('HRM_FACE_THRESHOLD', 0.48),
];
