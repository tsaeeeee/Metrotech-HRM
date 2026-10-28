<?php

namespace App\Mail;

final class HrmMailer
{
    public static function configure(string $name): void
    {
        // Explicit gateway selection; retain the existing dedicated SMTP path for SMTP installations.
        // Never route salary attachments into log/array or automatic failover transports.
        $settings = config('mail.default') === 'gateway'
            ? config('mail.mailers.gateway')
            : [...config('mail.mailers.smtp'), 'transport' => 'smtp', 'timeout' => 20];
        config(['mail.mailers.'.$name => $settings]);
    }
}
