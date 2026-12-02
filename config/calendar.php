<?php

return [
    'holidays_enabled' => env('HRM_HOLIDAYS_ENABLED', true),
    'google' => [
        'client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_CALENDAR_REDIRECT_URI'),
        'domains' => array_filter(array_map('trim', explode(',', env('GOOGLE_CALENDAR_DOMAINS', 'metrotech.id')))),
    ],
];
