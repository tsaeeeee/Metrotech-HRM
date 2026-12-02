<?php
namespace App\Http\Controllers;

use App\Domain\Calendar\CalendarView;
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
        return response()->view('calendar.index',compact('month','selectedDate')+$calendar->month($request->user(),$month))
            ->header('Cache-Control','private, no-store');
    }
    public function save(Request $request, ?CalendarNote $note = null)
    {
        if ($note) abort_unless($note->user_id===$request->user()->id,404);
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
        return redirect()->route('calendar.index',['month'=>substr($data['note_date'],0,7),'day'=>$data['note_date']])->with('success','Personal note saved.');
    }
    public function destroy(Request $request, CalendarNote $note)
    {
        abort_unless($note->user_id===$request->user()->id,404);
        $data=$request->validate(['version'=>['required','integer']]);
        Cache::lock('calendar:user:'.$request->user()->id,120)->block(3,function () use ($note,$data) {
            $note->refresh();
            if ($note->version!==(int)$data['version'] || $note->conflict) throw ValidationException::withMessages(['note'=>'This note changed. Reload first.']);
            $note->increment('version'); $note->delete();
        });
        $this->queue($request,$note->note_date->format('Y-m'));
        return redirect()->route('calendar.index',['month'=>$note->note_date->format('Y-m')])->with('success','Note removed. Google deletion is queued if connected.');
    }
    public function resolve(Request $request, int $id)
    {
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
        return redirect()->route('calendar.index')->with('success','Conflict resolved. Sync queued.');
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
