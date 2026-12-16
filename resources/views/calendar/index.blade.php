@extends('layouts.app')
@section('content')
@if(session('success'))<div class="message success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="message error" role="alert">{{ $errors->first() }}</div>@endif
@if($birthdayPreview ?? false)
    <aside class="birthday-preview-note" role="status">
        <span><strong>Birthday preview</strong> · The birthday marker for today is simulated only in your session. No employee record or colleague notification is changed.</span>
        <span class="birthday-preview-actions">
            <a class="text-link" href="{{ route('dashboard.hr', ['birthday_preview'=>1]) }}">Preview banner</a>
            <a class="text-link" href="{{ route('calendar.index') }}">Exit preview</a>
        </span>
    </aside>
@endif
<div class="calendar-page">
    @include('calendar.panel')
    <section class="panel calendar-settings"><div class="panel-heading"><h2>Google Calendar</h2></div><div class="calendar-content">
        @if(!\App\Domain\Calendar\GoogleCalendarClient::configured())
            <p>Google Calendar setup is pending. Personal notes are available now.</p>
        @else
            @if($calendarConnection && $calendarConnection->sync_status!=='disconnected')
                <p><strong>{{ $calendarConnection->email }}</strong></p>
                <p class="calendar-muted">{{ $calendarConnection->synced_at ? 'Last sync: '.$calendarConnection->synced_at->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : 'First sync is queued.' }}</p>
                @if($calendarConnection->sync_status==='attention')<p class="message warning">Sync needs attention. Saved events remain available. Try Sync Now; reconnect if Google permission has expired.</p>@endif
                <div class="calendar-inline">
                    <form method="POST" action="{{ route('calendar.sync') }}">@csrf<input type="hidden" name="month" value="{{ $month->format('Y-m') }}"><button class="button button-primary">Sync Now</button></form>
                    <a class="button button-outline" href="{{ route('google.connect') }}">Reconnect</a>
                </div>
                <details><summary>Office calendars to display</summary>
                    <form method="POST" action="{{ route('calendar.preferences') }}" class="form-stack">@csrf
                        <label><input type="checkbox" name="calendars[]" value="primary" @checked(in_array('primary',$calendarConnection->calendar_ids ?? []))> My office calendar</label>
                        @foreach($calendarConnection->available_calendars ?? [] as $source)
                            @if(!in_array($source['id'],[$calendarConnection->notes_calendar_id,$calendarConnection->email],true))
                                <label><input type="checkbox" name="calendars[]" value="{{ $source['id'] }}" @checked(in_array($source['id'],$calendarConnection->calendar_ids ?? []))> {{ $source['name'] }}</label>
                            @endif
                        @endforeach
                        <small>Select up to five calendars you can access.</small><button class="button button-outline">Save Calendars</button>
                    </form>
                </details>
                <form method="POST" action="{{ route('calendar.disconnect') }}" data-confirm="Disconnect Google Calendar? Existing Google events and your HRM notes will be kept.">@csrf<button class="text-link">Disconnect</button></form>
            @else
                <p>Connect your registered office account to show meetings and sync your personal notes both ways.</p>
                <a class="button button-primary" href="{{ route('google.connect') }}">Connect Office Account</a>
            @endif
        @endif
        <details><summary>How sync works</summary><p>Notes in the Google calendar created by HRM sync both ways, including edits and deletions. Your selected office calendars are displayed here; open Google to manage their invitations. Recurring events should be managed in Google.</p><p>Sync runs about every five minutes while the scheduler and queue worker are running. HRM permissions still control attendance, leave and payroll.</p></details>
        <details><summary>Holiday source</summary><p>Holiday and joint leave markers are provided by <a href="https://github.com/ahrulsyamil/indonesian-holidays" target="_blank" rel="noopener noreferrer">Indonesian Holidays API</a>, which links its data to government decrees. Updated daily when available. These markers do not change shifts or leave balances.</p></details>
        @php $profile = auth()->user()->employee()->where('is_active', true)->first(['share_birthday']); @endphp
        @if($profile)
            <details><summary>Birthday visibility</summary>
                <form action="{{ route('calendar.birthday') }}" method="POST" class="form-stack">
                    @csrf @method('PATCH')
                    <input type="hidden" name="share_birthday" value="0">
                    <label><input type="checkbox" name="share_birthday" value="1" @checked($profile->share_birthday)> Show my birthday to colleagues in HRM</label>
                    <small>HRM uses the day and month from your KTP. Your birth year stays private. Birthdays never sync to Google.</small>
                    <button type="submit" class="button button-outline">Save visibility</button>
                </form>
            </details>
        @endif
    </div></section>
</div>
<script defer src="{{ asset('assets/calendar.js') }}?v=3"></script>
@endsection
