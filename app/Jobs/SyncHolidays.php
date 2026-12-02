<?php
namespace App\Jobs;

use App\Domain\Calendar\HolidaySync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class SyncHolidays implements ShouldQueue
{
    use Queueable;
    public int $tries = 1;
    public function __construct(public int $year) { $this->onConnection('payroll')->onQueue('notifications'); }
    public function handle(HolidaySync $sync): void
    {
        if (!config('calendar.holidays_enabled')) return;
        $lock = Cache::lock('calendar:holidays:'.$this->year, 60);
        if (!$lock->get()) return;
        try { $sync->sync($this->year); }
        catch (\Throwable $e) {
            DB::table('calendar_holiday_syncs')->updateOrInsert(['year'=>$this->year], ['status'=>'unavailable','updated_at'=>now()]);
        } finally { $lock->release(); }
    }
}
