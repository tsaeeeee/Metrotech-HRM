<dialog id="{{ $dialogId }}" class="calendar-dialog">
    <form data-calendar-form method="POST" action="{{ $editingNote ? route('calendar.notes.update',$editingNote) : route('calendar.notes.store') }}" class="form-stack">@csrf
        @include('calendar.context-fields')
        @if($editingNote) @method('PATCH')<input type="hidden" name="version" value="{{ $editingNote->version }}">@endif
        <div class="calendar-inline"><h2>{{ $editingNote ? 'Edit Personal Note' : 'New Personal Note' }}</h2><button type="button" class="button button-outline" data-close-dialog aria-label="Close">×</button></div>
        <label>Date<input name="note_date" type="date" required value="{{ $editingNote?->note_date->toDateString() ?? $selectedDate }}" @if($editingNote?->google_time) readonly @endif></label>
        <label>Title<input name="title" maxlength="160" required value="{{ $editingNote?->title }}" autocomplete="off"></label>
        <label>Note<textarea name="content" rows="4" maxlength="2000">{{ $editingNote?->content }}</textarea></label>
        <small>Visible only to you in HRM. When connected, this note also syncs with your Metrotech HRM calendar in Google.</small>
        <button class="button button-primary">Save Note</button>
    </form>
</dialog>
