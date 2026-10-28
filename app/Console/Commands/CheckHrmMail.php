<?php

namespace App\Console\Commands;

use App\Mail\Transport\EmsGatewayTransport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class CheckHrmMail extends Command
{
    protected $signature = 'hrm:mail-check {--to= : Send one test message to this address; omit for a configuration-only check}';
    protected $description = 'Check EMS gateway configuration without exposing credentials, optionally sending a test email.';

    public function handle(): int
    {
        if (config('mail.default') !== 'gateway') {
            $this->error('Set MAIL_MAILER=gateway to use the EMS mail gateway.');
            return self::FAILURE;
        }
        try {
            $transport = new EmsGatewayTransport(trim(config('mail.mailers.gateway.endpoint', '')), trim(config('mail.mailers.gateway.secret', '')));
            $transport->assertConfigured();
            $recipient = trim((string) $this->option('to'));
            if (!$recipient) {
                $this->info('Gateway configuration is present. No network request or email sent. Use --to=your-address to test delivery.');
                return self::SUCCESS;
            }
            if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                $this->error('Provide one valid test recipient email address.');
                return self::FAILURE;
            }
            Mail::mailer('gateway')->raw('This is a test email from Metrotech HRM. No employee or payroll data is included.',
                fn ($message) => $message->to($recipient)->from('noreply@metrotech.id', 'Metrotech HRM')->subject('Metrotech HRM — Email Delivery Test'));
            $this->info('Gateway confirmed the test request. Check the inbox/spam folder and sender identity.');
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Gateway configuration or delivery could not be confirmed. Check the URL, secret and gateway deployment. Check the inbox before retrying.');
            return self::FAILURE;
        }
    }
}
