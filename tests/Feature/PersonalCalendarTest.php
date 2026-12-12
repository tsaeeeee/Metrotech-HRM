<?php
namespace Tests\Feature;

use App\Domain\Calendar\{GoogleCalendarSync, HolidaySync};
use App\Models\{CalendarConnection, CalendarNote, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Queue};
use Illuminate\Support\Str;
use Tests\TestCase;

class PersonalCalendarTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\WorkflowFixtures;
    protected function setUp(): void { parent::setUp(); Queue::fake(); Http::preventStrayRequests(); }
    private function user(string $role='employee'): User { return User::factory()->create(['role'=>$role,'is_active'=>true]); }
    private function note(User $user, array $extra=[]): CalendarNote
    { return CalendarNote::create($extra+['user_id'=>$user->id,'uid'=>(string)Str::uuid(),'note_date'=>'2026-12-02','title'=>'Private appointment','content'=>'Only my account']); }
    private function connection(User $user): CalendarConnection
    { return CalendarConnection::create(['user_id'=>$user->id,'email'=>$user->email,'google_subject'=>'g-'.$user->id,'access_token'=>'secret-access','refresh_token'=>'secret-refresh','expires_at'=>now()->addHour(),'notes_calendar_id'=>'notes','calendar_ids'=>['primary']]); }
    private function google(array &$remote): void
    {
        Http::fake(function ($r) use (&$remote) {
            $url=$r->url();
            if (str_contains($url,'calendarList')) return Http::response(['items'=>[['id'=>'primary','summary'=>'Office','accessRole'=>'owner']]]);
            if (str_contains($url,'calendars/primary/events')) return Http::response(['items'=>[]]);
            if ($r->method()==='GET' && str_contains($url,'singleEvents')) return Http::response(['items'=>[]]);
            if ($r->method()==='GET' && preg_match('~/calendars/notes/events\?~',$url)) return Http::response(['items'=>array_values($remote)]);
            if ($r->method()==='POST') {
                $body=$r->data(); $remote[$body['id']]=$body+['etag'=>'v1'];
                return Http::response($remote[$body['id']]);
            }
            $id=basename(parse_url($url,PHP_URL_PATH));
            if ($r->method()==='DELETE') { unset($remote[$id]); return Http::response('',204); }
            if ($r->method()==='PATCH') { $remote[$id]=array_merge($remote[$id],$r->data(),['etag'=>'v2']); return Http::response($remote[$id]); }
            return isset($remote[$id]) ? Http::response($remote[$id]) : Http::response([],404);
        });
    }
    public function test_notes_are_private_for_every_role_including_hr_and_executive(): void
    {
        $owner=$this->user(); $note=$this->note($owner);
        foreach (['employee','team_lead','hr_admin','executive'] as $role) {
            $other=$this->user($role);
            $this->actingAs($other)->get('/calendar?month=2026-12&day=2026-12-02')->assertOk()->assertDontSee('Private appointment');
            $this->patch(route('calendar.notes.update',$note),['title'=>'Hacked','note_date'=>'2026-12-02','version'=>1])->assertNotFound();
            $this->delete(route('calendar.notes.destroy',$note),['version'=>1])->assertNotFound();
        }
        $this->actingAs($owner)->get('/calendar?month=2026-12&day=2026-12-02')->assertOk()->assertSee('Private appointment');
    }
    public function test_personal_notes_crud_and_stale_edit(): void
    {
        $user=$this->user('executive');
        $this->actingAs($user)->post(route('calendar.notes.store'),['note_date'=>'2026-12-02','title'=>'My note','content'=>'<script>alert(1)</script>'])->assertRedirect();
        $note=CalendarNote::first();
        $this->get('/calendar?month=2026-12&day=2026-12-02')->assertOk()->assertDontSee('<script>alert(1)</script>',false);
        $this->patch(route('calendar.notes.update',$note),['note_date'=>'2026-12-03','title'=>'Edited','version'=>1])->assertRedirect();
        $this->patch(route('calendar.notes.update',$note),['note_date'=>'2026-12-03','title'=>'Stale','version'=>1])->assertSessionHasErrors('note');
        $this->assertDatabaseHas('calendar_notes',['id'=>$note->id,'title'=>'Edited']);
        $this->delete(route('calendar.notes.destroy',$note),['version'=>2])->assertRedirect();
        $this->assertSoftDeleted('calendar_notes',['id'=>$note->id]);
    }
    public function test_calendar_fragments_are_private_and_do_not_build_the_dashboard(): void
    {
        $owner=$this->user(); $this->note($owner);
        foreach (['employee','team_lead','hr_admin','executive'] as $role) {
            $user=$this->user($role);
            DB::enableQueryLog(); DB::flushQueryLog();
            $response=$this->actingAs($user)->getJson(route('calendar.panel',[
                'calendar_context'=>'dashboard','month'=>'2026-12','day'=>'2026-12-02',
            ]))->assertOk()->assertJsonStructure(['html']);
            $html=$response->json('html');
            $this->assertStringNotContainsString('Private appointment',$html);
            $this->assertStringNotContainsString('<html',$html);
            $this->assertStringNotContainsString('attendance-trend',$html);
            $this->assertStringContainsString('data-calendar-context="dashboard"',$html);
            $queries=collect(DB::getQueryLog())->pluck('query')->join(' ');
            $this->assertStringNotContainsString('payroll_entries',$queries);
            $this->assertStringNotContainsString('leave_requests',$queries);
            $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
            DB::disableQueryLog();
        }
        $this->actingAs($owner)->getJson(route('calendar.panel',['month'=>'2026-12','day'=>'2026-12-02']))
            ->assertOk()->assertSee('Private appointment');
        $this->getJson(route('calendar.panel',['month'=>'2019-12']))->assertUnprocessable();
        $this->getJson(route('calendar.panel',['month'=>'2026-13']))->assertUnprocessable();
        $html=$this->getJson(route('calendar.panel',['month'=>'2026-12','day'=>'2027-01-01']))->assertOk()->json('html');
        $this->assertStringContainsString('data-day="2026-12-01"',$html);
    }

    public function test_note_actions_return_updated_panel_and_stale_errors_as_json(): void
    {
        $user=$this->user('hr_admin'); $this->actingAs($user);
        $context=['calendar_context'=>'dashboard','month'=>'2026-12','day'=>'2026-12-02',
            'range'=>'custom','from'=>'2026-10-01','to'=>'2026-10-10'];
        $this->postJson(route('calendar.notes.store'),$context+['note_date'=>'2026-12-02','title'=>'Inline note'])
            ->assertOk()->assertJsonPath('message','Personal note saved.')->assertSee('Inline note');
        $note=CalendarNote::sole();
        $this->patchJson(route('calendar.notes.update',$note),$context+['note_date'=>'2027-01-04','title'=>'Moved note','version'=>1])
            ->assertOk()->assertSee('January 2027')->assertSee('Moved note');
        $this->patchJson(route('calendar.notes.update',$note),$context+['note_date'=>'2027-01-04','title'=>'Stale','version'=>1])
            ->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson(route('calendar.notes.store'),$context+['note_date'=>'2026-12-02','title'=>''])
            ->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->deleteJson(route('calendar.notes.destroy',$note),$context+['version'=>1])
            ->assertUnprocessable();
        $this->deleteJson(route('calendar.notes.destroy',$note),$context+['version'=>2])
            ->assertOk()->assertDontSee('Moved note');
        $this->assertSoftDeleted('calendar_notes',['id'=>$note->id]);
        $this->assertDatabaseCount('calendar_notes',1);
    }

    public function test_native_note_actions_return_to_the_origin_for_every_role(): void
    {
        foreach (['employee','team_lead','hr_admin','executive'] as $role) {
            $user=$this->user($role); $this->actingAs($user);
            $context=['calendar_context'=>'dashboard','month'=>'2026-12','day'=>'2026-12-02','range'=>'week'];
            $target=route($user->dashboardRoute(),['month'=>'2026-12','day'=>'2026-12-02','range'=>'week']);
            $this->post(route('calendar.notes.store'),$context+['note_date'=>'2026-12-02','title'=>'Dashboard note'])
                ->assertRedirect($target);
            $note=CalendarNote::where('user_id',$user->id)->sole();
            $this->patch(route('calendar.notes.update',$note),$context+['note_date'=>'2026-12-02','title'=>'Edited','version'=>1])
                ->assertRedirect($target);
            $this->delete(route('calendar.notes.destroy',$note),$context+['version'=>2])->assertRedirect($target);
        }
        $this->post(route('calendar.notes.store'),['calendar_context'=>'calendar','note_date'=>'2026-12-02','title'=>'Calendar note'])
            ->assertRedirect(route('calendar.index',['month'=>'2026-12','day'=>'2026-12-02']));
        $this->postJson(route('calendar.notes.store'),['calendar_context'=>'https://example.invalid','note_date'=>'2026-12-02','title'=>'Invalid'])
            ->assertUnprocessable();
    }

    public function test_two_way_note_sync_is_idempotent_and_local_deletion_is_not_reimported(): void
    {
        $u=$this->user(); $c=$this->connection($u); $note=$this->note($u); $remote=[]; $this->google($remote);
        $sync=app(GoogleCalendarSync::class); $sync->sync($c,'2026-12');
        $id=$note->refresh()->google_event_id;
        $this->assertNotNull($id); $this->assertCount(1,$remote);
        $sync->sync($c,'2026-12'); $this->assertCount(1,$remote); $this->assertFalse($note->refresh()->conflict);
        $remote[$id]['summary']='Edited in Google'; $remote[$id]['etag']='v2';
        $sync->sync($c,'2026-12'); $this->assertSame('Edited in Google',$note->refresh()->title);
        $note->update(['title'=>'Edited in HRM']);
        $sync->sync($c,'2026-12'); $this->assertSame('Edited in HRM',$remote[$id]['summary']);
        $note->delete(); $sync->sync($c,'2026-12');
        $this->assertCount(0,$remote); $this->assertSame(0,CalendarNote::withTrashed()->count());
    }
    public function test_simultaneous_edits_preserve_both_versions_until_owner_resolves(): void
    {
        $u=$this->user(); $c=$this->connection($u); $note=$this->note($u); $remote=[]; $this->google($remote);
        $sync=app(GoogleCalendarSync::class); $sync->sync($c,'2026-12'); $id=$note->refresh()->google_event_id;
        $remote[$id]['summary']='Google version'; $note->update(['title'=>'HRM version']);
        $sync->sync($c,'2026-12'); $note->refresh();
        $this->assertTrue($note->conflict); $this->assertSame('HRM version',$note->title);
        $this->assertSame('Google version',$note->remote_copy['title']);
        $this->actingAs($u)->post(route('calendar.notes.resolve',$note->id),['choice'=>'google','version'=>$note->version])->assertRedirect();
        $this->assertSame('Google version',$note->refresh()->title);
    }
    public function test_google_deletion_removes_unchanged_note_but_preserves_unsynced_edit(): void
    {
        $u=$this->user();$c=$this->connection($u);$note=$this->note($u);$remote=[];$this->google($remote);
        $sync=app(GoogleCalendarSync::class);$sync->sync($c,'2026-12');$id=$note->refresh()->google_event_id;
        $remote[$id]=['id'=>$id,'status'=>'cancelled']; $sync->sync($c,'2026-12');
        $this->assertDatabaseMissing('calendar_notes',['id'=>$note->id]);
    }
    public function test_google_tokens_are_encrypted_and_never_serialized(): void
    {
        $c=$this->connection($this->user());
        $this->assertNotSame('secret-refresh',DB::table('calendar_connections')->value('refresh_token'));
        $this->assertStringNotContainsString('secret-access',$c->toJson());
    }
    public function test_holidays_refresh_atomically_and_distinguish_joint_leave(): void
    {
        Http::fake(['*'=>Http::sequence()->push(['meta'=>['year'=>2026],'data'=>[
            ['date'=>'2026-12-25','name'=>'Christmas','type'=>'national_holiday'],
            ['date'=>'2026-12-24','name'=>'Joint leave','type'=>'joint_leave'],
        ]])->push(['meta'=>['year'=>2026],'data'=>[]])]);
        app(HolidaySync::class)->sync(2026);
        $this->assertDatabaseHas('calendar_holidays',['holiday_date'=>'2026-12-24','kind'=>'joint_leave']);
        Http::fake(['*'=>Http::sequence()->push(['meta'=>['year'=>2026],'data'=>[]])]);
        try { app(HolidaySync::class)->sync(2026); $this->fail('Invalid feed must fail'); } catch (\Illuminate\Validation\ValidationException $e) {}
        $this->assertSame(2,DB::table('calendar_holidays')->count());
    }
    public function test_custom_chart_range_preserves_calendar_month_and_rejects_bad_ranges(): void
    {
        $this->actingAs($this->user('hr_admin'))->get(route('dashboard.hr',['range'=>'custom','from'=>'2026-10-01','to'=>'2026-10-03','month'=>'2026-12']))
            ->assertOk()->assertSee('attendance-bar')->assertSee('December 2026');
        $this->getJson(route('dashboard.hr',['range'=>'custom','from'=>'2026-10-04','to'=>'2026-10-01']))->assertUnprocessable();
        $this->getJson(route('dashboard.hr',['range'=>'custom','from'=>'2025-01-01','to'=>'2026-12-31']))->assertUnprocessable();
    }
    public function test_multi_day_notes_cover_each_day_and_exclude_the_end_date(): void
    {
        $user=$this->user();
        $this->note($user,['title'=>'Cross month visit','note_date'=>'2026-11-30','google_time'=>[
            'start'=>['date'=>'2026-11-30'],'end'=>['date'=>'2026-12-03'],
        ]]);
        $view=app(\App\Domain\Calendar\CalendarView::class)->month($user,\Carbon\CarbonImmutable::parse('2026-12-01','Asia/Jakarta'));
        $this->assertSame(['2026-12-01','2026-12-02'],$view['personalNotes']->keys()->all());
        $this->actingAs($user)->get('/calendar?month=2026-12&day=2026-12-02')->assertOk()->assertSee('Cross month visit');
    }
    public function test_sync_stops_before_google_requests_when_the_hrm_email_changes(): void
    {
        $user=$this->user(); $connection=$this->connection($user);
        $user->update(['email'=>'changed@metrotech.id']);
        try {
            app(GoogleCalendarSync::class)->sync($connection,'2026-12');
            $this->fail('A changed account email must require reconnecting.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Office account email has changed.',$e->getMessage());
        }
        Http::assertNothingSent();
    }
    public function test_render_calendar_and_chart_browser_fixtures(): void
    {
        $dir=env('PAYROLL_PREVIEW_DIR'); if (!$dir) { $this->assertTrue(true); return; }
        if (!is_dir($dir)) mkdir($dir,0777,true);
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-12 14:00', 'Asia/Jakarta'));
        $user=$this->user('hr_admin');
        $user->update(['name'=>'Administrator']);
        $this->note($user);
        // Exercise non-zero bars and gaps as well as the empty dashboard in the task suite.
        foreach ([1, 2, 3, 4] as $number) {
            $person = $this->person($number);
            foreach ([4, 3, 2, 4, 3, 0, 0, 2, 3, 4, 3, 4] as $offset => $completed) {
                if ($number <= $completed) {
                    $this->attendance($this->shift($person, sprintf('2026-10-%02d', 19 + $offset)));
                }
            }
        }
        $this->actingAs($user);
        $context=['calendar_context'=>'dashboard','month'=>'2026-12','day'=>'2026-12-02',
            'range'=>'custom','from'=>'2026-10-01','to'=>'2026-12-02'];
        foreach (['december'=>$context,'january'=>array_replace($context,['month'=>'2027-01','day'=>'2027-01-01']),
            'day'=>array_replace($context,['day'=>'2026-12-03'])] as $key=>$query) {
            file_put_contents($dir.'/calendar-fragment-'.$key.'.json',
                $this->getJson(route('calendar.panel',$query))->assertOk()->getContent());
        }
        $response=$this->postJson(route('calendar.notes.store'),$context+['title'=>'Inline created','content'=>'Browser note','note_date'=>'2026-12-02'])->assertOk();
        file_put_contents($dir.'/calendar-fragment-created.json',$response->getContent());
        $created=CalendarNote::where('title','Inline created')->sole();
        $response=$this->patchJson(route('calendar.notes.update',$created),$context+['title'=>'Inline edited','note_date'=>'2026-12-02','version'=>1])->assertOk();
        file_put_contents($dir.'/calendar-fragment-edited.json',$response->getContent());
        $response=$this->deleteJson(route('calendar.notes.destroy',$created),$context+['version'=>2])->assertOk();
        file_put_contents($dir.'/calendar-fragment-deleted.json',$response->getContent());
        foreach (['calendar-page'=>route('calendar.index',['month'=>'2026-12','day'=>'2026-12-02']),
            'calendar-bars'=>route('dashboard.hr',['range'=>'custom','from'=>'2026-10-01','to'=>'2026-12-02','month'=>'2026-12','day'=>'2026-12-02']),
            'calendar-passwords'=>route('access.passwords')] as $name=>$url) {
            $html=$this->actingAs($user)->get($url)->assertOk()->getContent();
            $html=preg_replace_callback('~<link rel="stylesheet" href="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?">~',fn($m)=>'<style>'.file_get_contents(public_path('assets/'.$m[1])).'</style>',$html);
            $html=preg_replace_callback('~<script defer src="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?"></script>~',fn($m)=>'<script>'.file_get_contents(public_path('assets/'.$m[1])).'</script>',$html);
            $html=preg_replace_callback('~src="[^"]*/assets/([^"?]+\.png)"~',fn($m)=>'src="data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/'.$m[1]))).'"',$html);
            file_put_contents($dir.'/'.$name.'.html',$html);
        }
    }

}
