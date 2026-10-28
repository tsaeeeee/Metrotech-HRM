<?php
namespace App\Domain\Payroll;
use App\Mail\PayslipMail;
use App\Models\{PayrollEntry, User};
use Illuminate\Support\Facades\Mail;

final class PayslipDelivery
{
    public function send(User $actor, PayrollEntry $entry, array $data, bool $queued = false): void
    {
        abort_unless($actor->hasRole('hr_admin'),403);
        if (!config('payroll.email_enabled')) PayrollManager::reject('Payroll email is not enabled. Configure the approved SMTP first.');
        if ($queued ? ($entry->delivery_status !== 'queued' || $entry->version !== (int) $data['version']) : $entry->delivery_status === 'queued') PayrollManager::reject('This payslip is already queued or has changed.');
        if ($entry->status !== 'paid') PayrollManager::reject('Confirm payment before sending a payslip.');
        $recipient = $entry->payload['email'] ?? '';
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) PayrollManager::reject('The approved recipient email is invalid. Use the employee portal for this slip.');
        try { $pdf = app(PayslipPdf::class)->generate($entry); }
        catch (\Throwable) { PayrollManager::reject('The protected PDF could not be generated. No email was attempted.'); }
        $manager = app(PayrollManager::class);
        $claimed = $manager->mutate($entry,$data['version'],$actor,'email_started',function ($locked) use ($data, $queued) {
            if ($locked->status !== 'paid') PayrollManager::reject('Confirm payment first.');
            if ($locked->delivery_status === 'sent') PayrollManager::reject('This slip has already been sent.');
            if ($queued && $locked->delivery_status !== 'queued') PayrollManager::reject('This queue claim is no longer valid.');
            if (!$queued && $locked->delivery_status === 'queued') PayrollManager::reject('This payslip is already queued.');
            if (!$queued && $locked->delivery_status !== 'ready') {
                if ($locked->delivery_status === 'sending' && $locked->delivery_started_at->greaterThan(now()->subMinutes(5))) PayrollManager::reject('Email delivery is still in progress.');
                if (empty($data['retry_confirmed']) || empty(trim($data['note'] ?? ''))) PayrollManager::reject('Check SMTP delivery first, then confirm retry with a reason. A retry may send a duplicate.');
            }
            $locked->delivery_status = 'sending'; $locked->delivery_started_at = now();
        },$data['note'] ?? null);
        try {
            // Dedicated SMTP only: no log/failover transport can silently expose a salary slip.
            config(['mail.mailers.payroll'=>[...config('mail.mailers.smtp'), 'transport'=>'smtp', 'timeout'=>20]]);
            Mail::mailer('payroll')->to($recipient)->send(new PayslipMail($entry->period,$pdf,$entry->reference));
        } catch (\Throwable) {
            $manager->mutate($claimed,$claimed->version,$actor,'email_uncertain',fn ($locked) => $locked->delivery_status = 'uncertain');
            PayrollManager::reject('SMTP did not confirm delivery. Check the mail server before retrying; the message may have been accepted.');
        }
        // A crash after SMTP acceptance leaves "sending" for manual reconciliation, never an automatic retry.
        $manager->mutate($claimed,$claimed->version,$actor,'email_sent',function ($locked) { $locked->delivery_status = 'sent'; $locked->emailed_at = now(); });
    }

    public function confirm(User $actor, PayrollEntry $entry, array $data): void
    {
        abort_unless($actor->hasRole('hr_admin'),403);
        app(PayrollManager::class)->mutate($entry,$data['version'],$actor,'email_confirmed',function ($locked) {
            if ($locked->status !== 'paid' || !in_array($locked->delivery_status,['sending','uncertain'],true)) PayrollManager::reject('No uncertain delivery to reconcile.');
            if ($locked->delivery_started_at->greaterThan(now()->subMinutes(5))) PayrollManager::reject('Wait for the current delivery attempt to finish.');
            $locked->delivery_status = 'sent'; $locked->emailed_at = now();
        },$data['note']);
    }
}
