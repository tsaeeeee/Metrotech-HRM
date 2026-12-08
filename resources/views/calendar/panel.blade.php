@php
    $calendarRoute = request()->routeIs('calendar.index') ? 'calendar.index' : auth()->user()->dashboardRoute();
    $calendarFilters = request()->only(['range','from','to']);
    $compactDashboardCalendar = !request()->routeIs('calendar.index');
    $dayNotes = $personalNotes->get($selectedDate, collect());
    $dayHolidays = $holidays->get($selectedDate, collect());
    $dayStart = \Carbon\CarbonImmutable::parse($selectedDate, 'Asia/Jakarta');
    $dayEvents = $googleEvents->filter(fn ($e) => \Carbon\CarbonImmutable::parse($e->starts_at,'UTC')->lt($dayStart->addDay()) && \Carbon\CarbonImmutable::parse($e->ends_at,'UTC')->gt($dayStart));
@endphp
<section class="panel dashboard-calendar-panel" aria-labelledby="ops-calendar-title">
    <div class="panel-heading"><h2 id="ops-calendar-title">Calendar</h2>
        <div class="ops-calendar-switch">
            <a aria-label="Previous month" href="{{ route($calendarRoute,array_merge($calendarFilters,['month'=>$month->subMonthNoOverflow()->format('Y-m')])) }}">@include('partials.icon',['name'=>'chevron-left'])</a>
            <strong>{{ $month->format('F Y') }}</strong>
            <a aria-label="Next month" href="{{ route($calendarRoute,array_merge($calendarFilters,['month'=>$month->addMonthNoOverflow()->format('Y-m')])) }}">@include('partials.icon',['name'=>'chevron-right'])</a>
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
                    $dateStart=\Carbon\CarbonImmutable::parse($date,'Asia/Jakarta');
                    $hasEvent=$googleEvents->contains(fn ($e)=>\Carbon\CarbonImmutable::parse($e->starts_at,'UTC')->lt($dateStart->addDay()) && \Carbon\CarbonImmutable::parse($e->ends_at,'UTC')->gt($dateStart));
                @endphp
                <a class="ops-calendar-day {{ $month->addDays($day-1)->isWeekend() ? 'weekend' : '' }} {{ $holiday ? 'holiday' : '' }} {{ $date===$selectedDate ? 'selected' : '' }} {{ $date===now('Asia/Jakarta')->toDateString() ? 'today' : '' }}"
                   data-calendar-day="{{ $date }}" href="{{ route($calendarRoute,array_merge($calendarFilters,['month'=>$month->format('Y-m'),'day'=>$date])) }}"
                   aria-label="{{ $month->addDays($day-1)->format('d F Y') }}{{ $holiday ? ': '.$holidays->get($date)->pluck('name')->join(', ') : '' }}{{ $hasNote ? ', personal notes' : '' }}{{ $hasEvent ? ', Google events' : '' }}" @if($date===$selectedDate) aria-current="date" @endif>
                    <span>{{ $day }}</span><span class="ops-date-dots" aria-hidden="true">
                        @if($counts['scheduled'])<i class="scheduled"></i>@endif
                        @if($counts['issues'])<i class="issue"></i>@endif
                        @if($hasNote)<i class="note"></i>@endif
                        @if($hasEvent)<i class="google"></i>@endif
                    </span>
                </a>
            @endfor
            @for($blank=$month->dayOfWeek+$month->daysInMonth;$blank<42;$blank++)<span class="ops-empty-day" aria-hidden="true"></span>@endfor
        </div>
        <div class="ops-calendar-detail">
            <div class="calendar-inline"><strong>{{ $dayStart->format('D, d M Y') }}</strong><button class="button button-outline" type="button" data-open-dialog="new-calendar-note">Add Note</button></div>
            @if(isset($calendarDaily[$selectedDate]) && (!$compactDashboardCalendar || $calendarDaily[$selectedDate]['scheduled'] || $calendarDaily[$selectedDate]['completed'] || $calendarDaily[$selectedDate]['issues']))
                <p class="row-secondary">{{ $calendarDaily[$selectedDate]['scheduled'] }} shifts · {{ $calendarDaily[$selectedDate]['completed'] }} completed @if($calendarDaily[$selectedDate]['issues']) · {{ $calendarDaily[$selectedDate]['issues'] }} issues @endif</p>
            @endif
            @foreach($dayHolidays as $holiday)
                <div class="calendar-agenda holiday-agenda">@unless($compactDashboardCalendar)<span class="calendar-source">{{ $holiday->kind==='joint_leave' ? 'Joint leave' : 'National holiday' }}</span>@endunless<strong>{{ $holiday->name }}</strong></div>
            @endforeach
            @foreach($dayNotes as $note)
                <article class="calendar-agenda">@unless($compactDashboardCalendar)<span class="calendar-source">Personal note{{ $note->google_time ? ' · Google event dates retained' : '' }}</span>@endunless<strong>{{ $note->title }}</strong><p>{{ $note->content }}</p>
                    @if($note->conflict)
                        <details class="calendar-conflict"><summary>Sync conflict — review both versions</summary>
                            <p>HRM: {{ $note->trashed() ? 'Deleted in HRM' : $note->title.' — '.$note->content }}</p>
                            <p>Google: {{ ($note->remote_copy['cancelled'] ?? false) ? 'Deleted in Google' : ($note->remote_copy['title'] ?? '').' — '.($note->remote_copy['content'] ?? '') }}</p>
                            <form method="POST" action="{{ route('calendar.notes.resolve',$note->id) }}">@csrf<input type="hidden" name="version" value="{{ $note->version }}"><button class="button button-outline" name="choice" value="hrm">Keep HRM</button><button class="button button-outline" name="choice" value="google">Keep Google</button></form>
                        </details>
                    @else
                        <div class="calendar-inline"><button class="button button-outline" type="button" data-open-dialog="note-{{ $note->id }}">Edit</button>
                            <form method="POST" action="{{ route('calendar.notes.destroy',$note) }}" data-confirm="Delete this personal note? It will also be removed from your connected HRM Google calendar.">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $note->version }}"><button class="button button-danger-outline">Delete</button></form>
                        </div>
                        @include('calendar.note-dialog',['dialogId'=>'note-'.$note->id,'editingNote'=>$note])
                    @endif
                </article>
            @endforeach
            @foreach($dayEvents as $event)
                <article class="calendar-agenda"><span class="calendar-source">{{ $compactDashboardCalendar ? 'Google' : 'Google Calendar' }} · {{ $event->all_day ? 'All day' : \Carbon\CarbonImmutable::parse($event->starts_at,'UTC')->setTimezone('Asia/Jakarta')->format('H:i') }}</span><strong>{{ $event->title }}</strong>
                    @if($event->url)<a class="text-link" href="{{ $event->url }}" target="_blank" rel="noopener noreferrer">Open in Google Calendar</a>@endif
                </article>
            @endforeach
            @if($dayNotes->isEmpty() && $dayEvents->isEmpty() && $dayHolidays->isEmpty())<p class="calendar-muted">No notes or events for this date.</p>@endif
            @if(isset($calendarNotes) && in_array(auth()->user()->role,['hr_admin','executive'],true))
                <details class="calendar-office-note"><summary>Office note</summary>
                @if(auth()->user()->role==='hr_admin')
                    <form action="{{ route('dashboard.notes.save') }}" method="POST" class="ops-note-form">@csrf
                        <input type="hidden" name="note_date" id="ops-note-date" value="{{ $selectedDate }}"><input type="hidden" name="range" value="{{ in_array($period ?? '',['today','week','month']) ? $period : 'week' }}">
                        <span class="visually-hidden">{{ $calendarNotes[$selectedDate] ?? '' }}</span><label for="ops-note-content" class="visually-hidden">Shared office note</label><input id="ops-note-content" name="content" maxlength="200" value="{{ $calendarNotes[$selectedDate] ?? '' }}" placeholder="Shared with HR and Executive"><button class="button button-primary">Save</button>
                    </form>
                @else<p id="ops-note-readonly">{{ $calendarNotes[$selectedDate] ?? 'No note for this date.' }}</p>@endif
                </details>
            @endif
        </div>
        @unless($compactDashboardCalendar)<div class="ops-calendar-key"><span><i class="note"></i> My notes</span><span><i class="google"></i> Google</span><span class="holiday-key">● Holidays</span></div>@endunless
        <div class="calendar-footer">
            @unless($compactDashboardCalendar)
            @if($holidayState?->synced_at)<span>Holidays updated {{ \Carbon\CarbonImmutable::parse($holidayState->synced_at)->setTimezone('Asia/Jakarta')->format('d M H:i') }}{{ $holidayState->status==='unavailable' ? ' · showing saved data' : '' }}</span>
            @else<span>Holiday dates {{ $holidayState?->status==='unavailable' ? 'not available for this year yet' : 'awaiting sync' }}.</span>@endif
            @endunless
            @if($compactDashboardCalendar)<a class="text-link" href="{{ route('calendar.index',['month'=>$month->format('Y-m'),'day'=>$selectedDate]) }}">Open full calendar @include('partials.icon',['name'=>'arrow-right'])</a>@endif
        </div>
    </div>
    @include('calendar.note-dialog',['dialogId'=>'new-calendar-note','editingNote'=>null])
</section>
