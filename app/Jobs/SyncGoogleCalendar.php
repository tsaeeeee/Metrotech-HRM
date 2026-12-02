<?php
namespace App\Jobs;

use App\Domain\Calendar\GoogleCalendarSync;
use App\Models\CalendarConnection;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class SyncGoogleCalendar implements ShouldQueue
{
    use Queueable;
    public int $tries = 1;
    public int $timeout = 75;
    public function __construct(public int $connectionId, public string $month)
    { $this->onConnection('payroll')->onQueue('notifications'); }
    public function handle(GoogleCalendarSync $sync): void
    {
        $c=CalendarConnection::find($this->connectionId);
        if (!$c || !$c->access_token || !$c->refresh_token) return;
        $lock=Cache::lock('calendar:user:'.$c->user_id,120);
        if (!$lock->get()) return;
        try {
            $c->refresh();
            $sync->sync($c,$this->month);
        } catch (\Throwable $e) {
            // Do not persist HTTP exceptions: they can contain bearer tokens or private event data.
            $c->update(['sync_status'=>'attention']);
        } finally { $lock->release(); }
    }
}
