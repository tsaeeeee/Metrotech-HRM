<?php
namespace App\Domain\Calendar;

use App\Models\CalendarConnection;
use Illuminate\Support\Facades\Http;

final class GoogleCalendarClient
{
    public const SCOPES = 'openid email https://www.googleapis.com/auth/calendar.readonly https://www.googleapis.com/auth/calendar.app.created';
    public static function configured(): bool
    {
        return (bool) (config('calendar.google.client_id') && config('calendar.google.client_secret') && config('calendar.google.redirect_uri'));
    }
    public function token(array $params): array
    {
        $r = Http::asForm()->connectTimeout(5)->timeout(15)->withoutRedirecting()
            ->post('https://oauth2.googleapis.com/token', $params + [
                'client_id'=>config('calendar.google.client_id'), 'client_secret'=>config('calendar.google.client_secret'),
            ]);
        if (!$r->successful() || !is_string($r->json('access_token'))) throw new \RuntimeException('Google authorization needs reconnecting.');
        return $r->json();
    }
    public function identity(string $accessToken): array
    {
        $r = Http::withToken($accessToken)->connectTimeout(5)->timeout(15)->withoutRedirecting()
            ->get('https://openidconnect.googleapis.com/v1/userinfo');
        if (!$r->successful() || !$r->json('sub')) throw new \RuntimeException('Google identity could not be verified.');
        return $r->json();
    }
    public function request(CalendarConnection $c, string $method, string $path, array $data = [], ?string $etag = null): \Illuminate\Http\Client\Response
    {
        if (!$c->access_token || !$c->refresh_token) throw new \RuntimeException('Reconnect Google Calendar.');
        if (!$c->expires_at || $c->expires_at->lt(now()->addMinute())) {
            $token = $this->token(['grant_type'=>'refresh_token','refresh_token'=>$c->refresh_token]);
            $c->update(['access_token'=>$token['access_token'],'expires_at'=>now()->addSeconds((int) ($token['expires_in'] ?? 3600))]);
        }
        $http = Http::withToken($c->access_token)->acceptJson()->connectTimeout(5)->timeout(12)->withoutRedirecting();
        if ($etag) $http = $http->withHeaders(['If-Match'=>$etag]);
        return $http->send($method, 'https://www.googleapis.com/calendar/v3/'.$path,
            strtoupper($method) === 'GET' ? ['query'=>$data] : ['json'=>$data]);
    }
    public function items(CalendarConnection $c, string $path, array $params = []): array
    {
        $items = []; $page = null;
        for ($n=0; $n<20; $n++) {
            $r = $this->request($c, 'GET', $path, $params + ['maxResults'=>250] + ($page ? ['pageToken'=>$page] : []));
            if (!$r->successful() || !is_array($r->json('items', []))) throw new \RuntimeException('Google calendar could not be read.');
            $items = [...$items, ...$r->json('items', [])];
            $page = $r->json('nextPageToken');
            if (!$page) return $items;
        }
        throw new \RuntimeException('Calendar response exceeds the sync limit.');
    }
    public function eventPath(CalendarConnection $c, ?string $id = null): string
    {
        return 'calendars/'.rawurlencode($c->notes_calendar_id).'/events'.($id ? '/'.rawurlencode($id) : '');
    }
}
