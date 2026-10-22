<details class="panel wf-history">
    <summary>Activity · {{ $events->count() }}</summary>
    @forelse($events as $event)
        <div class="wf-event"><strong>{{ ucfirst($event->action) }}</strong> · {{ $event->actor?->name ?? 'User' }}
            <time>{{ $event->created_at->setTimezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</time>
            @if($event->note)<p>{{ $event->note }}</p>@endif
        </div>
    @empty<p>No activity yet.</p>@endforelse
</details>
