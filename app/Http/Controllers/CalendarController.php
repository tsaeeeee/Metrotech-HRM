<?php
namespace App\Http\Controllers;

use App\Domain\Calendar\{BirthdayPreview, CalendarView};
use App\Jobs\SyncGoogleCalendar;
use App\Models\{CalendarConnection, CalendarNote};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CalendarController extends Controller
{
    public function index(Request $request, CalendarView $calendar)
    {
        $data=$request->validate(['month'=>['nullable','date_format:Y-m'],'day'=>['nullable','date_format:Y-m-d']]);
        $month=CarbonImmutable::createFromFormat('!Y-m',$data['month'] ?? now('Asia/Jakarta')->format('Y-m'),'Asia/Jakarta');
        abort_if($month->year<2020 || $month->year>2100,422);
        $selectedDate=$data['day'] ?? ($month->isCurrentMonth() ? now('Asia/Jakarta')->toDateString() : $month->toDateString());
        if (substr($selectedDate,0,7)!==$month->format('Y-m')) $selectedDate=$month->toDateString();
        $birthdayPreview = BirthdayPreview::enabled($request);
        $calendarData = $calendar->month($request->user(), $month);
        if ($birthdayPreview) {
            $calendarData = BirthdayPreview::calendar($calendarData, $month, CarbonImmutable::today('Asia/Jakarta'));
        }
        return response()->view('calendar.index',compact('month','selectedDate','birthdayPreview')+$calendarData)
            ->header('Cache-Control','private, no-store');
    }
    public function birthday(Request $request)
    {
        $request->validate(['share_birthday' => ['required', 'boolean']]);
        $employee = $request->user()->employee()->where('is_active', true)->firstOrFail();
        $employee->share_birthday = $request->boolean('share_birthday');
        $employee->save();

        return back()->with('success', 'Birthday visibility saved.');
    }

    /** Return only this user's calendar, without dashboard charts/navigation queries. */
    public function panel(Request $request)
    {
        $context = $this->context($request);
        return response()->json(['html'=>$this->panelHtml($request,$context)])
            ->header('Cache-Control','private, no-store');
    }

    private function context(Request $request): array
    {
        $context = $request->validate([
            'calendar_context'=>['nullable','in:dashboard,calendar'],
            'birthday_preview'=>['nullable','in:1'],
            'month'=>['nullable','date_format:Y-m'],
            'day'=>['nullable','date_format:Y-m-d','after_or_equal:2020-01-01','before:2101-01-01'],
            'range'=>['nullable','in:today,week,month,custom'],
            'from'=>['required_if:range,custom','nullable','date_format:Y-m-d'],
            'to'=>['required_if:range,custom','nullable','date_format:Y-m-d','after_or_equal:from'],
        ]);
        if (isset($context['month']) && ((int)substr($context['month'],0,4)<2020 || (int)substr($context['month'],0,4)>2100)) {
            throw ValidationException::withMessages(['month'=>'Choose a month between 2020 and 2100.']);
        }
        if (($context['range'] ?? null)==='custom' && CarbonImmutable::parse($context['from'])->diffInDays(CarbonImmutable::parse($context['to']))>365) {
            throw ValidationException::withMessages(['to'=>'Choose a range of at most 366 days.']);
        }
        return $context;
    }

    private function panelHtml(Request $request, array $context): string
    {
        $month = CarbonImmutable::createFromFormat('!Y-m',$context['month'] ?? now('Asia/Jakarta')->format('Y-m'),'Asia/Jakarta');
        abort_if($month->year<2020 || $month->year>2100,422);
        $selectedDate = $context['day'] ?? ($month->isCurrentMonth() ? now('Asia/Jakarta')->toDateString() : $month->toDateString());
        if (substr($selectedDate,0,7)!==$month->format('Y-m')) $selectedDate=$month->toDateString();
        $calendarContext = $context['calendar_context'] ?? 'calendar';
        $calendarFilters = array_intersect_key($context,array_flip(['range','from','to']));
        // Match existing visibility: organization counts are only on management dashboards.
        $calendarDaily = $calendarContext==='dashboard' && in_array($request->user()->role,['hr_admin','executive'],true)
            ? app(\App\Support\AttendanceDashboard::class)->calendarMonth($month) : [];
        $birthdayPreview = BirthdayPreview::enabled($request);
        $calendarData = app(CalendarView::class)->month($request->user(),$month);
        if ($birthdayPreview) {
            $calendarData = BirthdayPreview::calendar($calendarData, $month, CarbonImmutable::today('Asia/Jakarta'));
        }
        return view('calendar.panel',compact('month','selectedDate','calendarContext','calendarFilters','calendarDaily','birthdayPreview')
            + $calendarData)->render();
    }

    private function completed(Request $request, array $context, string $date, string $message)
    {
        $context['month']=substr($date,0,7);
        $context['day']=$date;
        if ($request->expectsJson()) {
            return response()->json(['html'=>$this->panelHtml($request,$context),'message'=>$message])
                ->header('Cache-Control','private, no-store');
        }
        $route = ($context['calendar_context'] ?? 'calendar')==='dashboard'
            ? $request->user()->dashboardRoute() : 'calendar.index';
        unset($context['calendar_context']);
        return redirect()->route($route,$context)->with('success',$message);
    }

    public function save(Request $request, ?CalendarNote $note = null)
    {
        if ($note) abort_unless($note->user_id===$request->user()->id,404);
        $context=$this->context($request);
        $data=$request->validate(['note_date'=>['required','date_format:Y-m-d','after_or_equal:2020-01-01','before:2101-01-01'],
            'title'=>['required','string','max:160'],'content'=>['nullable','string','max:2000'],
            'version'=>[$note ? 'required' : 'nullable','integer','min:1']]);
        Cache::lock('calendar:user:'.$request->user()->id,120)->block(3,function () use ($request,$data,$note) {
            if ($note) {
                $note->refresh();
                if ($note->version!==(int)$data['version'] || $note->conflict) throw ValidationException::withMessages(['note'=>'This note changed. Reload or resolve its sync conflict first.']);
                if ($note->google_time && $data['note_date']!==$note->note_date->toDateString()) throw ValidationException::withMessages(['note_date'=>'Change the date of a timed or multi-day event in Google Calendar.']);
                $note->fill(['title'=>$data['title'],'content'=>$data['content'] ?? '','note_date'=>$data['note_date'],'version'=>$note->version+1])->save();
            } else CalendarNote::create(['user_id'=>$request->user()->id,'uid'=>(string) Str::uuid(),
                'title'=>$data['title'],'content'=>$data['content'] ?? '','note_date'=>$data['note_date']]);
        });
        $this->queue($request,substr($data['note_date'],0,7));
        return $this->completed($request,$context,$data['note_date'],'Personal note saved.');
    }
    public function destroy(Request $request, CalendarNote $note)
    {
        abort_unless($note->user_id===$request->user()->id,404);
        $context=$this->context($request);
        $data=$request->validate(['version'=>['required','integer']]);
        Cache::lock('calendar:user:'.$request->user()->id,120)->block(3,function () use ($note,$data) {
            $note->refresh();
            if ($note->version!==(int)$data['version'] || $note->conflict) throw ValidationException::withMessages(['note'=>'This note changed. Reload first.']);
            $note->increment('version'); $note->delete();
        });
        $this->queue($request,$note->note_date->format('Y-m'));
        return $this->completed($request,$context,$context['day'] ?? $note->note_date->toDateString(),'Note removed. Google deletion is queued if connected.');
    }
    public function resolve(Request $request, int $id)
    {
        $context=$this->context($request);
        $data=$request->validate(['choice'=>['required','in:hrm,google'],'version'=>['required','integer']]);
        Cache::lock('calendar:user:'.$request->user()->id,120)->block(3,function () use ($request,$id,$data) {
            $note=CalendarNote::withTrashed()->where('user_id',$request->user()->id)->findOrFail($id);
            if (!$note->conflict || $note->version!==(int)$data['version']) throw ValidationException::withMessages(['note'=>'Conflict changed. Reload first.']);
            $remote=$note->remote_copy;
            if ($data['choice']==='google') {
                if ($remote['cancelled'] ?? false) { $note->forceDelete(); return; }
                $note->restore(); $note->fill(collect($remote)->only(['title','content','note_date','google_time'])->all());
                $note->synced_hash=$note->fingerprint(); $note->google_etag=$remote['etag'] ?? null;
            } elseif ($remote['cancelled'] ?? false) {
                if ($note->trashed()) { $note->forceDelete(); return; }
                $note->uid=(string)Str::uuid(); $note->google_event_id=null; $note->synced_hash=null;
            } else {
                $note->synced_hash=(new CalendarNote($remote))->fingerprint(); $note->google_etag=$remote['etag'] ?? null;
            }
            $note->conflict=false; $note->remote_copy=null; $note->version++; $note->save();
        });
        $this->queue($request,now('Asia/Jakarta')->format('Y-m'));
        return $this->completed($request,$context,$context['day'] ?? now('Asia/Jakarta')->toDateString(),'Conflict resolved. Sync queued.');
    }
    public function sync(Request $request)
    {
        $data=$request->validate(['month'=>['required','date_format:Y-m']]);
        $this->queue($request,$data['month']);
        return redirect()->route('calendar.index',['month'=>$data['month']])->with('success','Sync queued. Refresh shortly to see the latest events.');
    }
    private function queue(Request $request,string $month): void
    {
        $c=CalendarConnection::where('user_id',$request->user()->id)->first();
        if ($c?->access_token) SyncGoogleCalendar::dispatch($c->id,$month);
    }
}
