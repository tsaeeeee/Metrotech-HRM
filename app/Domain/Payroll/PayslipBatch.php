<?php
namespace App\Domain\Payroll;

use App\Jobs\SendPayslip;
use App\Models\{PayrollEntry, User};
use Illuminate\Support\Facades\{Crypt, DB, Queue};

final class PayslipBatch
{
    public function preview(User $actor, string $period): array
    {
        abort_unless($actor->hasRole('hr_admin'), 403);
        $entries = PayrollEntry::where('period', $period)->where('status', 'paid')
            ->whereNotNull('approved_at')->whereNotNull('approved_by')->where('delivery_status', 'ready')->orderBy('id')->limit(501)->get();
        if ($entries->count() > 500) PayrollManager::reject('More than 500 payslips are ready. Send individual slips first to reduce this batch.');
        $token = Crypt::encryptString(json_encode(['actor'=>$actor->id, 'period'=>$period, 'expires'=>now()->addMinutes(30)->timestamp,
            'entries'=>$entries->map(fn ($e) => ['id'=>$e->id,'version'=>$e->version])->all()], JSON_THROW_ON_ERROR));
        return compact('entries', 'token', 'period');
    }

    public function queue(User $actor, string $token): int
    {
        abort_unless($actor->hasRole('hr_admin'), 403);
        if (!config('payroll.email_enabled')) PayrollManager::reject('Payroll email is not enabled. Configure the mail provider first.');
        try { $batch = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { PayrollManager::reject('This email batch is invalid. Open a new preview.'); }
        if ($batch['actor'] !== $actor->id || $batch['expires'] <= now()->timestamp || !$batch['entries'] || count($batch['entries']) > 500) {
            PayrollManager::reject('This email batch is empty, expired or belongs to another administrator. Open a new preview.');
        }
        // The dedicated database queue uses the same database transaction as the claim.
        // No salary, recipient, PDF bytes or password are serialized into jobs.
        return DB::transaction(function () use ($actor, $batch) {
            foreach ($batch['entries'] as $item) {
                $entry = PayrollEntry::findOrFail($item['id']);
                $claimed = app(PayrollManager::class)->mutate($entry, $item['version'], $actor, 'email_queued', function ($locked) use ($batch) {
                    if ($locked->period !== $batch['period'] || $locked->status !== 'paid' || !$locked->approved_at || !$locked->approved_by || $locked->delivery_status !== 'ready') {
                        PayrollManager::reject('A payslip changed. No new emails were queued; review a fresh batch.');
                    }
                    if (!filter_var($locked->payload['email'] ?? '', FILTER_VALIDATE_EMAIL)) PayrollManager::reject('A recipient email is invalid. Review the payslip before sending.');
                    $locked->delivery_status = 'queued';
                });
                Queue::connection('payroll')->push(new SendPayslip($claimed->id, $actor->id, $claimed->version), '', 'payroll');
            }
            return count($batch['entries']);
        });
    }
}
