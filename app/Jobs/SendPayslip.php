<?php
namespace App\Jobs;

use App\Domain\Payroll\{PayrollManager, PayslipDelivery};
use App\Models\{PayrollEntry, User};
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendPayslip implements ShouldQueue
{
    use InteractsWithQueue;
    public int $tries = 1;
    public int $timeout = 90;
    public bool $failOnTimeout = true;

    public function __construct(public int $entryId, public int $actorId, public int $version) {}

    public function handle(PayslipDelivery $delivery): void
    {
        $entry = PayrollEntry::find($this->entryId);
        // Replayed or manually retried jobs never resend an already claimed slip.
        if (!$entry || $entry->version !== $this->version || $entry->delivery_status !== 'queued') return;
        try {
            $actor = User::findOrFail($this->actorId);
            $delivery->send($actor, $entry, ['version'=>$this->version], queued: true);
        } catch (\Throwable) {
            // No provider exception text (which can contain credentials/recipient data) is logged.
            $this->recover();
        }
    }

    public function failed(?\Throwable $exception): void { $this->recover(); }

    private function recover(): void
    {
        try {
            $entry = PayrollEntry::find($this->entryId);
            $actor = User::find($this->actorId);
            if (!$entry || !$actor) return;
            if ($entry->delivery_status === 'queued' && $entry->version === $this->version) {
                app(PayrollManager::class)->mutate($entry, $entry->version, $actor, 'email_queue_failed', fn ($e) => $e->delivery_status = 'ready');
            } elseif ($entry->delivery_status === 'sending' && $entry->version === $this->version + 1) {
                app(PayrollManager::class)->mutate($entry, $entry->version, $actor, 'email_uncertain', fn ($e) => $e->delivery_status = 'uncertain');
            }
        } catch (\Throwable) { /* Preserve claimed state for manual reconciliation if storage is unavailable. */ }
    }
}
