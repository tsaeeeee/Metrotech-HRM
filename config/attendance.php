<?php

return [
    'prune_photos' => env('HRM_PRUNE_PHOTOS', false),
    'face_pilot' => env('HRM_FACE_PILOT', false),
    'face_trial_account' => env('HRM_FACE_TRIAL_ACCOUNT'),
    'face_key' => env('HRM_FACE_KEY'),
    // Provisional pilot operating point, not a probability.
    'face_threshold' => (float) env('HRM_FACE_THRESHOLD', 0.48),
];
