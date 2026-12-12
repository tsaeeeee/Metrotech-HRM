<input type="hidden" name="calendar_context" value="{{ $calendarContext }}">
<input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
<input type="hidden" name="day" value="{{ $selectedDate }}">
@foreach($calendarFilters as $filter=>$value)
    <input type="hidden" name="{{ $filter }}" value="{{ $value }}">
@endforeach
