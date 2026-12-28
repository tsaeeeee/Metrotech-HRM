<?php
namespace App\Console\Commands;

use App\Jobs\{SyncHolidays, SyncGoogleCalendar};
use App\Models\CalendarConnection;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class DispatchCalendarSync extends Command
{
    protected $signature='hrm:calendar-dispatch {--loop : Run continuously in the calendar scheduler container}';
    protected $description='Queue private Google calendar synchronization and daily Indonesian holiday refreshes';
    public function handle(): int
    {
        $running=true;
        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM,function () use (&$running) { $running=false; });
            pcntl_signal(SIGINT,function () use (&$running) { $running=false; });
        }
        do {
            if (!$this->laravel->isDownForMaintenance()) {
                // Also work on hosts without a separate schedule:run cron.
                // Existing cron jobs still use routes/console.php.
                $local = now('Asia/Jakarta');
                if ($local->hour >= 3 && Cache::add('attendance:maintenance:'.$local->toDateString(), true, 86400)) {
                    \Illuminate\Support\Facades\DB::table('attendance_face_verifications')
                        ->whereNull('attendance_punch_id')->where('created_at', '<', now()->subDays(30))->delete();
                    if (config('attendance.prune_photos')) $this->call('hrm:prune-attendance-evidence');
                }
                $month=now('Asia/Jakarta')->format('Y-m');
                CalendarConnection::whereNotNull('refresh_token')->whereHas('user',fn ($q)=>$q->where('is_active',true))
                    ->chunkById(100,function ($connections) use ($month) {
                        foreach ($connections as $c) if (Cache::add('calendar:queued:'.$c->user_id.':'.$month,true,300)) SyncGoogleCalendar::dispatch($c->id,$month);
                    });
                if (config('calendar.holidays_enabled')) foreach ([now('Asia/Jakarta')->year,now('Asia/Jakarta')->year+1] as $year)
                    if (Cache::add('calendar:holiday-daily:'.$year,true,86400)) SyncHolidays::dispatch($year);
            }
            if (!$this->option('loop')) break;
            for ($n=0;$n<30 && $running;$n++) sleep(10);
        } while ($running);
        return self::SUCCESS;
    }
}
