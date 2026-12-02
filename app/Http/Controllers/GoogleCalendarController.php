<?php
namespace App\Http\Controllers;

use App\Domain\Calendar\GoogleCalendarClient;
use App\Jobs\SyncGoogleCalendar;
use App\Models\{CalendarConnection, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Cache, DB};
use Illuminate\Validation\ValidationException;

class GoogleCalendarController extends Controller
{
    public function connect(Request $request)
    {
        abort_unless(GoogleCalendarClient::configured(),503,'Google Calendar is not configured yet.');
        $state=bin2hex(random_bytes(32)); $verifier=bin2hex(random_bytes(32));
        $request->session()->put('calendar.oauth', ['state'=>$state,'verifier'=>$verifier,'user_id'=>Auth::id(),'expires'=>time()+600]);
        $params=[
            'client_id'=>config('calendar.google.client_id'),'redirect_uri'=>config('calendar.google.redirect_uri'),
            'response_type'=>'code','scope'=>GoogleCalendarClient::SCOPES,'access_type'=>'offline',
            'prompt'=>'consent select_account','state'=>$state,'code_challenge_method'=>'S256',
            'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),
        ];
        if ($request->user()) $params['login_hint']=$request->user()->email;
        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query($params));
    }
    public function callback(Request $request, GoogleCalendarClient $api)
    {
        $state=$request->session()->pull('calendar.oauth');
        $destination=Auth::check() ? 'calendar.index' : 'login';
        try {
            if (!GoogleCalendarClient::configured() || !$state || ($state['expires'] ?? 0)<time()
                || !is_string($request->query('state')) || !hash_equals($state['state'],$request->query('state'))
                || $state['user_id'] !== Auth::id() || !$request->filled('code') || $request->has('error')) {
                throw new \RuntimeException('Invalid OAuth session.');
            }
            $token=$api->token(['grant_type'=>'authorization_code','code'=>$request->query('code'),
                'redirect_uri'=>config('calendar.google.redirect_uri'),'code_verifier'=>$state['verifier']]);
            $identity=$api->identity($token['access_token']);
            $email=strtolower($identity['email'] ?? '');
            $domains=array_map('strtolower',config('calendar.google.domains',[]));
            if (($identity['email_verified'] ?? false) !== true || !in_array(strtolower($identity['hd'] ?? ''),$domains,true)
                || !in_array(substr(strrchr($email,'@') ?: '',1),$domains,true)) throw new \RuntimeException('Use the verified office account.');
            $users=User::whereRaw('LOWER(email) = ?',[$email])->get();
            $user=$users->count()===1 ? $users->first() : null;
            if (!$user || !$user->is_active || $user->employee()->where('is_active',false)->exists()
                || (Auth::check() && Auth::id()!==$user->id)) throw new \RuntimeException('Account does not match.');
            if (isset($token['scope'])) {
                foreach (['https://www.googleapis.com/auth/calendar.readonly','https://www.googleapis.com/auth/calendar.app.created'] as $scope)
                    if (!in_array($scope,explode(' ',$token['scope']),true)) throw new \RuntimeException('Calendar access was not granted.');
            }
            $connection=Cache::lock('calendar:user:'.$user->id,120)->block(3,function () use ($user,$identity,$token,$email) {
                $c=CalendarConnection::firstOrNew(['user_id'=>$user->id]);
                if ($c->exists && $c->google_subject!==$identity['sub']) throw new \RuntimeException('Different Google identity.');
                $refresh=$token['refresh_token'] ?? $c->refresh_token;
                if (!$refresh) throw new \RuntimeException('Offline access was not granted.');
                $c->fill(['google_subject'=>$identity['sub'],'email'=>$email,'access_token'=>$token['access_token'],
                    'refresh_token'=>$refresh,'expires_at'=>now()->addSeconds((int) ($token['expires_in'] ?? 3600)),
                    'calendar_ids'=>$c->calendar_ids ?? ['primary'],'sync_status'=>'pending'])->save();
                return $c;
            });
            if (!Auth::check()) { Auth::login($user); $request->session()->regenerate(); }
            SyncGoogleCalendar::dispatch($connection->id,now('Asia/Jakarta')->format('Y-m'));
            return redirect()->route('calendar.index')->with('success','Office account connected. Calendar sync is queued.')
                ->header('Referrer-Policy','no-referrer')->header('Cache-Control','no-store');
        } catch (\Throwable $e) {
            return redirect()->route($destination)->withErrors(['google'=>'Google connection failed. Use your active HRM office email and grant Calendar access, then try again.'])
                ->header('Referrer-Policy','no-referrer')->header('Cache-Control','no-store');
        }
    }
    public function preferences(Request $request)
    {
        $data=$request->validate(['calendars'=>['nullable','array','max:5'],'calendars.*'=>['string','distinct','max:255']]);
        Cache::lock('calendar:user:'.$request->user()->id,120)->block(3,function () use ($request,$data) {
            $c=CalendarConnection::where('user_id',$request->user()->id)->firstOrFail();
            $ids=$data['calendars'] ?? [];
            $allowed=array_merge(['primary'],array_column($c->available_calendars ?? [],'id'));
            if (array_diff($ids,$allowed)) throw ValidationException::withMessages(['calendars'=>'Choose a calendar from your connected account.']);
            $c->update(['calendar_ids'=>$ids,'sync_status'=>'pending']);
            DB::table('calendar_events')->where('user_id',$c->user_id)->whereNotIn('calendar_id',$ids)->delete();
            SyncGoogleCalendar::dispatch($c->id,now('Asia/Jakarta')->format('Y-m'));
        });
        return redirect()->route('calendar.index')->with('success','Calendar selection saved.');
    }
    public function disconnect(Request $request)
    {
        Cache::lock('calendar:user:'.$request->user()->id,120)->block(3,function () use ($request) {
            $c=CalendarConnection::where('user_id',$request->user()->id)->first();
            if ($c) $c->update(['access_token'=>null,'refresh_token'=>null,'expires_at'=>null,'sync_status'=>'disconnected']);
            DB::table('calendar_events')->where('user_id',$request->user()->id)->delete();
        });
        return redirect()->route('calendar.index')->with('success','Disconnected. Notes are kept; existing Google events were not deleted.');
    }
}
