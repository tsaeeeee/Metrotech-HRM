<?php

return [
    // Default denied. Pilot: only explicitly allowlisted test accounts.
    // Enabling a production-wide attendance mode is intentionally not available
    // until runtime, evidence retention and staff privacy controls are signed off.
    'pilot_enabled' => filter_var(env('HRM_ATTENDANCE_PILOT_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'pilot_emails' => array_values(array_filter(array_map(
        'trim', explode(',', (string) env('HRM_ATTENDANCE_PILOT_EMAILS', ''))
    ))),
];
