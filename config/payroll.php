<?php
return [
    // Explicit opt-in. Payroll never falls back to the log or failover mailer.
    'email_enabled' => (bool) env('PAYROLL_EMAIL_ENABLED', false),
    'from' => 'noreply@metrotech.id',
    'qpdf' => '/usr/bin/qpdf',
    'font' => '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
];
