@php
    $calendarContext = $calendarContext ?? (request()->routeIs('calendar.index') ? 'calendar' : 'dashboard');
    $compactDashboardCalendar = $calendarContext === 'dashboard';
    $calendarRoute = $compactDashboardCalendar ? auth()->user()->dashboardRoute() : 'calendar.index';
    $calendarFilters = $calendarFilters ?? request()->only(['range','from','to']);
    $dayNotes = $personalNotes->get($selectedDate, collect());
    $dayHolidays = $holidays->get($selectedDate, collect());
    $dayBirthdays = $birthdays[$selectedDate] ?? [];
    $dayStart = \Carbon\CarbonImmutable::parse($selectedDate, 'Asia/Jakarta');
    $dayEvents = $googleEvents->filter(fn ($e) => \Carbon\CarbonImmutable::parse($e->starts_at,'UTC')->lt($dayStart->addDay()) && \Carbon\CarbonImmutable::parse($e->ends_at,'UTC')->gt($dayStart));
@endphp
<section class="panel dashboard-calendar-panel" aria-labelledby="ops-calendar-title" data-calendar-panel data-calendar-endpoint="{{ route('calendar.panel') }}" data-calendar-context="{{ $calendarContext }}" data-month="{{ $month->format('Y-m') }}" data-day="{{ $selectedDate }}">
    <div class="panel-heading"><h2 id="ops-calendar-title">@include('partials.icon',['name'=>'calendar']) Calendar</h2>
        <div class="ops-calendar-switch">
            <a data-calendar-nav="previous" aria-label="Previous month" href="{{ route($calendarRoute,array_merge($calendarFilters,['month'=>$month->subMonthNoOverflow()->format('Y-m')])) }}">@include('partials.icon',['name'=>'chevron-left'])</a>
            <strong>{{ $month->format('F Y') }}</strong>
            <a data-calendar-nav="next" aria-label="Next month" href="{{ route($calendarRoute,array_merge($calendarFilters,['month'=>$month->addMonthNoOverflow()->format('Y-m')])) }}">@include('partials.icon',['name'=>'chevron-right'])</a>
        </div>
    </div>
    <div class="ops-calendar-body" id="ops-calendar" data-date="{{ $selectedDate }}">
        <div class="ops-calendar-grid" aria-label="Calendar dates for {{ $month->format('F Y') }}">
            @foreach(['SUN','MON','TUE','WED','THU','FRI','SAT'] as $weekday)<span class="ops-weekday">{{ $weekday }}</span>@endforeach
            @for($n=0;$n<$month->dayOfWeek;$n++)<span class="ops-empty-day"></span>@endfor
            @for($day=1;$day<=$month->daysInMonth;$day++)
                @php
                    $date=$month->addDays($day-1)->toDateString();
                    $counts=$calendarDaily[$date] ?? ['scheduled'=>0,'completed'=>0,'issues'=>0];
                    $holiday=$holidays->has($date);
                    $hasNote=$personalNotes->has($date);
                    $hasBirthday=isset($birthdays[$date]);
                    $dateStart=\Carbon\CarbonImmutable::parse($date,'Asia/Jakarta');
                    $hasEvent=$googleEvents->contains(fn ($e)=>\Carbon\CarbonImmutable::parse($e->starts_at,'UTC')->lt($dateStart->addDay()) && \Carbon\CarbonImmutable::parse($e->ends_at,'UTC')->gt($dateStart));
                @endphp
                <a class="ops-calendar-day {{ $month->addDays($day-1)->isWeekend() ? 'weekend' : '' }} {{ $holiday ? 'holiday' : '' }} {{ $date===$selectedDate ? 'selected' : '' }} {{ $date===now('Asia/Jakarta')->toDateString() ? 'today' : '' }}"
                   data-calendar-nav="day" data-calendar-day="{{ $date }}" href="{{ route($calendarRoute,array_merge($calendarFilters,['month'=>$month->format('Y-m'),'day'=>$date])) }}"
                   aria-label="{{ $month->addDays($day-1)->format('d F Y') }}{{ $holiday ? ': '.$holidays->get($date)->pluck('name')->join(', ') : '' }}{{ $hasBirthday ? ', birthday' : '' }}{{ $hasNote ? ', personal notes' : '' }}{{ $hasEvent ? ', Google events' : '' }}" @if($date===$selectedDate) aria-current="date" @endif>
                    <span>{{ $day }}</span><span class="ops-date-dots" aria-hidden="true">
                        @if($counts['scheduled'] || ($counts['present'] ?? 0))<i class="scheduled"></i>@endif
                        @if($counts['issues'])<i class="issue"></i>@endif
                        @if($hasNote)<i class="note"></i>@endif
                        @if($hasEvent)<i class="google"></i>@endif
                        @if($hasBirthday)<i class="birthday-dot"></i>@endif
                    </span>
                </a>
            @endfor
            @for($blank=$month->dayOfWeek+$month->daysInMonth;$blank<42;$blank++)<span class="ops-empty-day" aria-hidden="true"></span>@endfor
        </div>
        <div class="ops-calendar-detail">
            <div class="calendar-inline"><strong>{{ $dayStart->format('D, d M Y') }}</strong><button class="button button-outline" type="button" data-open-dialog="new-calendar-note">Add Note</button></div>
            @if(isset($calendarDaily[$selectedDate]) && (!$compactDashboardCalendar || $calendarDaily[$selectedDate]['scheduled'] || ($calendarDaily[$selectedDate]['present'] ?? 0) || $calendarDaily[$selectedDate]['completed'] || $calendarDaily[$selectedDate]['issues']))
                <p class="row-secondary">{{ $calendarDaily[$selectedDate]['present'] ?? 0 }} clock-ins · {{ $calendarDaily[$selectedDate]['scheduled'] }} shifts · {{ $calendarDaily[$selectedDate]['completed'] }} completed @if($calendarDaily[$selectedDate]['issues']) · {{ $calendarDaily[$selectedDate]['issues'] }} issues @endif</p>
            @endif
            @if($dayBirthdays)
                <div class="calendar-agenda birthday-agenda">
                    @include('partials.birthday-cake')
                    <span><strong>{{ count($dayBirthdays) === 1 ? 'Birthday' : 'Birthdays' }}</strong> · {{ collect($dayBirthdays)->join(', ', ' and ') }}</span>
                </div>
            @endif
            @foreach($dayHolidays as $holiday)
                <div class="calendar-agenda holiday-agenda">@unless($compactDashboardCalendar)<span class="calendar-source">{{ $holiday->kind==='joint_leave' ? 'Joint leave' : 'National holiday' }}</span>@endunless<strong>{{ $holiday->name }}</strong></div>
            @endforeach
            @foreach($dayNotes as $note)
                <article class="calendar-agenda calendar-note">
                    <div class="calendar-note-heading">
                        <strong>{{ $note->title }}</strong>
                        @unless($note->conflict)
                        <div class="calendar-note-actions">
                            <button class="button button-outline" type="button" data-open-dialog="note-{{ $note->id }}" aria-label="Edit note: {{ $note->title }}" title="Edit note">@include('partials.icon',['name'=>'edit'])</button>
                            <form data-calendar-form method="POST" action="{{ route('calendar.notes.destroy',$note) }}" data-confirm="Delete this personal note? It will also be removed from your connected HRM Google calendar.">@csrf @method('DELETE') @include('calendar.context-fields')<input type="hidden" name="version" value="{{ $note->version }}"><button class="button button-danger-outline" type="submit" aria-label="Delete note: {{ $note->title }}" title="Delete note">@include('partials.icon',['name'=>'trash'])</button></form>
                        </div>
                        @endunless
                    </div>
                    @if(!$compactDashboardCalendar && $note->google_time)<span class="calendar-source">Google event dates retained</span>@endif
                    @if(filled($note->content))<p>{{ $note->content }}</p>@endif
                    @if($note->conflict)
                        <details class="calendar-conflict"><summary>Sync conflict — review both versions</summary>
                            <p>HRM: {{ $note->trashed() ? 'Deleted in HRM' : $note->title.' — '.$note->content }}</p>
                            <p>Google: {{ ($note->remote_copy['cancelled'] ?? false) ? 'Deleted in Google' : ($note->remote_copy['title'] ?? '').' — '.($note->remote_copy['content'] ?? '') }}</p>
                            <form data-calendar-form method="POST" action="{{ route('calendar.notes.resolve',$note->id) }}">@csrf @include('calendar.context-fields')<input type="hidden" name="version" value="{{ $note->version }}"><button class="button button-outline" name="choice" value="hrm">Keep HRM</button><button class="button button-outline" name="choice" value="google">Keep Google</button></form>
                        </details>
                    @else
                        @include('calendar.note-dialog',['dialogId'=>'note-'.$note->id,'editingNote'=>$note])
                    @endif
                </article>
            @endforeach
            @foreach($dayEvents as $event)
                <article class="calendar-agenda"><span class="calendar-source">{{ $compactDashboardCalendar ? 'Google' : 'Google Calendar' }} · {{ $event->all_day ? 'All day' : \Carbon\CarbonImmutable::parse($event->starts_at,'UTC')->setTimezone('Asia/Jakarta')->format('H:i') }}</span><strong>{{ $event->title }}</strong>
                    @if($event->url)<a class="text-link" href="{{ $event->url }}" target="_blank" rel="noopener noreferrer">Open in Google Calendar</a>@endif
                </article>
            @endforeach
            @if(!$dayBirthdays && $dayNotes->isEmpty() && $dayEvents->isEmpty() && $dayHolidays->isEmpty())<p class="calendar-muted">No notes or events for this date.</p>@endif

        </div>
        @unless($compactDashboardCalendar)<div class="ops-calendar-key"><span><i class="note"></i> My notes</span><span><i class="google"></i> Google</span><span class="holiday-key">● Holidays</span>@if($birthdays)<span><i class="birthday-dot"></i> Birthdays</span>@endif</div>@endunless
        <div class="calendar-footer">
            <div data-calendar-status role="status" hidden></div>
            @unless($compactDashboardCalendar)
            @if($holidayState?->synced_at)<span>Holidays updated {{ \Carbon\CarbonImmutable::parse($holidayState->synced_at)->setTimezone('Asia/Jakarta')->format('d M H:i') }}{{ $holidayState->status==='unavailable' ? ' · showing saved data' : '' }}</span>
            @else<span>Holiday dates {{ $holidayState?->status==='unavailable' ? 'not available for this year yet' : 'awaiting sync' }}.</span>@endif
            @endunless
            @if($compactDashboardCalendar)<a class="text-link" href="{{ route('calendar.index',['month'=>$month->format('Y-m'),'day'=>$selectedDate]) }}">Open full calendar @include('partials.icon',['name'=>'arrow-right'])</a>@endif
        </div>
    </div>
    @include('calendar.note-dialog',['dialogId'=>'new-calendar-note','editingNote'=>null])
</section>
