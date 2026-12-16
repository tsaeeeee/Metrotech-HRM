<?php
namespace App\Domain\Calendar;

use App\Jobs\{SyncHolidays, SyncGoogleCalendar};
use App\Models\{CalendarConnection, CalendarNote, User};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Cache, DB};

final class CalendarView
{
    public function month(User $user, CarbonImmutable $month): array
    {
        $from=$month->startOfMonth(); $to=$from->addMonth();
        $connection=CalendarConnection::where('user_id',$user->id)->first();
        $holidayState=DB::table('calendar_holiday_syncs')->where('year',$month->year)->first();
        if (config('calendar.holidays_enabled') && (!$holidayState?->synced_at || CarbonImmutable::parse($holidayState->synced_at)->lt(now()->subDay()))) {
            if (Cache::add('calendar:holiday-queued:'.$month->year,true,600)) SyncHolidays::dispatch($month->year);
        }
        if ($connection?->access_token && Cache::add('calendar:queued:'.$user->id.':'.$month->format('Y-m'),true,300))
            SyncGoogleCalendar::dispatch($connection->id,$month->format('Y-m'));
        return app(Birthdays::class)->month($user, $month, CarbonImmutable::today('Asia/Jakarta')) + [
            'personalNotes'=>$this->notesForMonth($user,$from,$to),
            'holidays'=>DB::table('calendar_holidays')->whereBetween('holiday_date',[$from->toDateString(),$to->subDay()->toDateString()])->get()->groupBy('holiday_date'),
            'googleEvents'=>DB::table('calendar_events')->where('user_id',$user->id)->where('starts_at','<',$to->utc())->where('ends_at','>',$from->utc())->orderBy('starts_at')->get(),
            'calendarConnection'=>$connection, 'holidayState'=>$holidayState,
        ];
    }
    private function notesForMonth(User $user, CarbonImmutable $from, CarbonImmutable $to)
    {
        $notes=CalendarNote::withTrashed()->where('user_id',$user->id)
            ->where(fn ($q)=>$q->whereNull('deleted_at')->orWhere('conflict',true))
            ->where('note_date','<',$to->toDateString())
            ->where(fn ($q)=>$q->where('note_date','>=',$from->toDateString())->orWhereNotNull('google_time'))
            ->orderBy('id')->get();
        $days=collect();
        foreach ($notes as $note) {
            $start=CarbonImmutable::parse($note->note_date->toDateString(),'Asia/Jakarta');
            $end=$note->google_time
                ? CarbonImmutable::parse($note->google_time['end']['date'] ?? $note->google_time['end']['dateTime'],'Asia/Jakarta')->setTimezone('Asia/Jakarta')
                : $start->addDay();
            for ($day=$start->max($from);$day->lt($end) && $day->lt($to);$day=$day->addDay()) {
                $date=$day->toDateString();
                if (!$days->has($date)) $days->put($date,collect());
                $days->get($date)->push($note);
            }
        }
        return $days;
    }

}
