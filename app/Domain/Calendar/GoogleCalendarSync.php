<?php
namespace App\Domain\Calendar;

use App\Models\{CalendarConnection, CalendarNote};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GoogleCalendarSync
{
    public function __construct(private GoogleCalendarClient $api) {}

    public function sync(CalendarConnection $c, string $month): void
    {
        if (!$c->user?->is_active || $c->user->employee()->where('is_active', false)->exists()) return;
        if (strcasecmp($c->email,$c->user->email)!==0) throw new \RuntimeException('Office account email has changed.');
        $calendars = $this->api->items($c, 'users/me/calendarList');
        $available = collect($calendars)->filter(fn ($v) => in_array($v['accessRole'] ?? '', ['reader','writer','owner'],true))
            ->map(fn ($v) => ['id'=>$v['id'],'name'=>$v['summary'] ?? 'Calendar'])->values()->all();
        $c->update(['available_calendars'=>$available]);
        if (!$c->notes_calendar_id) {
            $r = $this->api->request($c, 'POST', 'calendars', [
                'summary'=>'Metrotech HRM — Personal notes', 'timeZone'=>'Asia/Jakarta',
                'description'=>'Personal notes synchronized with Metrotech HRM. Company rosters remain managed in HRM.',
            ]);
            if (!$r->successful() || !$r->json('id')) throw new \RuntimeException('Could not create the HRM notes calendar.');
            $c->update(['notes_calendar_id'=>$r->json('id')]);
        }

        // Read the complete notes collection before reconciling; a partial page is never treated as deletion.
        $remote = collect($this->api->items($c, $this->api->eventPath($c), ['showDeleted'=>'true']))->keyBy('id');
        foreach (CalendarNote::withTrashed()->where('user_id',$c->user_id)->orderBy('id')->get() as $note) {
            $id = $note->google_event_id;
            if (!$id) {
                if ($note->trashed()) { $note->forceDelete(); continue; }
                $id = hash('sha256', $note->uid);
                $r = $this->api->request($c, 'POST', $this->api->eventPath($c).'?sendUpdates=none', ['id'=>$id] + $this->payload($note));
                if ($r->status() === 409) $r = $this->api->request($c, 'GET', $this->api->eventPath($c,$id));
                if (!$r->successful()) throw new \RuntimeException('A note could not be exported.');
                $note->update(['google_event_id'=>$id]);
                $remote[$id] = $r->json();
                if ($this->hash($r->json()) === $note->fingerprint()) {
                    $note->update(['google_etag'=>$r->json('etag'),'synced_hash'=>$note->fingerprint()]);
                    continue;
                }
            }
            $event = $remote->get($id);
            if (!$event) {
                $r = $this->api->request($c,'GET',$this->api->eventPath($c,$id));
                if (in_array($r->status(),[404,410],true)) $event=['id'=>$id,'status'=>'cancelled'];
                elseif ($r->successful()) $event=$r->json();
                else throw new \RuntimeException('A note could not be checked.');
            }
            if ($note->conflict) continue;
            $cancelled = ($event['status'] ?? '') === 'cancelled';
            $localChanged = $note->trashed() || $note->fingerprint() !== $note->synced_hash;
            $remoteChanged = $cancelled || $this->hash($event) !== $note->synced_hash;
            if (!$cancelled && !$note->trashed() && $this->hash($event) === $note->fingerprint()) {
                $note->update(['synced_hash'=>$note->fingerprint(),'google_etag'=>$event['etag'] ?? null]);
            } elseif ($localChanged && $remoteChanged) {
                // Both copies changed: preserve both and let the owner choose. No silent last-writer-wins.
                $note->update(['conflict'=>true,'remote_copy'=>$this->copy($event)]);
            } elseif ($localChanged) {
                $r = $this->api->request($c, $note->trashed() ? 'DELETE' : 'PATCH',
                    $this->api->eventPath($c,$id).'?sendUpdates=none', $note->trashed() ? [] : $this->payload($note), $event['etag'] ?? null);
                if ($r->status() === 412) throw new \RuntimeException('Google changed during sync; retry to compare both copies.');
                if (!$r->successful()) throw new \RuntimeException('A note could not be updated.');
                if ($note->trashed()) { $note->forceDelete(); $remote->forget($id); }
                else $note->update(['synced_hash'=>$note->fingerprint(),'google_etag'=>$r->json('etag')]);
            } elseif ($remoteChanged) {
                if ($cancelled) $note->forceDelete();
                else {
                    $note->fill($this->attributes($event));
                    $note->version++;
                    $note->synced_hash=$note->fingerprint(); $note->google_etag=$event['etag'] ?? null;
                    $note->save();
                }
            }
        }
        foreach ($remote as $id=>$event) {
            if (($event['status'] ?? '') === 'cancelled' || isset($event['recurrence']) || isset($event['recurringEventId'])) continue;
            if (CalendarNote::withTrashed()->where('user_id',$c->user_id)->where('google_event_id',$id)->exists()) continue;
            $note = new CalendarNote($this->attributes($event) + ['user_id'=>$c->user_id,'uid'=>(string) Str::uuid(),
                'google_event_id'=>$id,'google_etag'=>$event['etag'] ?? null]);
            $note->synced_hash=$note->fingerprint(); $note->save();
        }

        // Primary/selected office calendars are displayed privately; only the app-created notes calendar is writable.
        $from = CarbonImmutable::createFromFormat('!Y-m',$month,'Asia/Jakarta')->startOfMonth();
        $to = $from->addMonth();
        $ids = array_unique([...array_slice($c->calendar_ids ?? ['primary'],0,5),$c->notes_calendar_id]);
        $rows=[];
        foreach ($ids as $calendar) {
            $events=$this->api->items($c,'calendars/'.rawurlencode($calendar).'/events',[
                'singleEvents'=>'true','timeMin'=>$from->toRfc3339String(),'timeMax'=>$to->toRfc3339String(),
            ]);
            foreach ($events as $event) {
                if (($event['status'] ?? '') === 'cancelled') continue;
                if ($calendar === $c->notes_calendar_id && !isset($event['recurringEventId'])) continue;
                $allDay=isset($event['start']['date']);
                $start=CarbonImmutable::parse($event['start']['date'] ?? $event['start']['dateTime'], 'Asia/Jakarta')->utc();
                $end=CarbonImmutable::parse($event['end']['date'] ?? $event['end']['dateTime'], 'Asia/Jakarta')->utc();
                $url=$event['htmlLink'] ?? null;
                if (!$url || parse_url($url,PHP_URL_SCHEME)!=='https' || !in_array(parse_url($url,PHP_URL_HOST),['www.google.com','calendar.google.com'],true)) $url=null;
                $rows[]=['user_id'=>$c->user_id,'calendar_id'=>$calendar,'event_id'=>$event['id'],
                    'title'=>mb_substr($event['summary'] ?? 'Busy',0,255),'starts_at'=>$start,'ends_at'=>$end,
                    'all_day'=>$allDay,'url'=>$url,'created_at'=>now(),'updated_at'=>now()];
            }
        }
        DB::transaction(function () use ($c,$from,$to,$rows) {
            DB::table('calendar_events')->where('user_id',$c->user_id)->where('starts_at','<',$to->utc())
                ->where('ends_at','>',$from->utc())->delete();
            foreach (array_chunk($rows,100) as $chunk) DB::table('calendar_events')->upsert($chunk,['user_id','calendar_id','event_id'],['title','starts_at','ends_at','all_day','url','updated_at']);
            $c->update(['synced_at'=>now(),'sync_status'=>'synced']);
        });
    }

    public function attributes(array $event): array
    {
        if (!isset($event['start'],$event['end'])) throw new \RuntimeException('Unsupported Google event.');
        $date=isset($event['start']['date']) ? $event['start']['date'] : CarbonImmutable::parse($event['start']['dateTime'])->setTimezone('Asia/Jakarta')->toDateString();
        $time=['start'=>$event['start'],'end'=>$event['end']];
        if (isset($event['start']['date'],$event['end']['date']) && CarbonImmutable::parse($date)->addDay()->toDateString()===$event['end']['date']) $time=null;
        if (isset($event['recurrence'])) $time['recurrence']=$event['recurrence'];
        return ['title'=>$event['summary'] ?? 'Untitled note','content'=>strip_tags($event['description'] ?? ''),'note_date'=>$date,'google_time'=>$time];
    }
    public function hash(array $event): string { return (new CalendarNote($this->attributes($event)))->fingerprint(); }
    public function copy(array $event): array
    {
        return ($event['status'] ?? '') === 'cancelled' ? ['cancelled'=>true] : $this->attributes($event) + ['etag'=>$event['etag'] ?? null];
    }
    private function payload(CalendarNote $note): array
    {
        return ['summary'=>$note->title,'description'=>$note->content ?? ''] + ($note->google_time ?? [
            'start'=>['date'=>$note->note_date->toDateString()], 'end'=>['date'=>$note->note_date->addDay()->toDateString()],
        ]);
    }
}
