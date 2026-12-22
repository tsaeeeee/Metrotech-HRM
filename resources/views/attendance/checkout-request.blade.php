@php($pendingCheckout = $session->pendingCheckout())
@if($pendingCheckout)
    <a class="button button-outline" href="{{ route('attendance.cases', ['case' => $pendingCheckout->id]) }}">Request pending</a>
@else
    <a class="button button-outline" href="{{ route('attendance.cases', ['checkout' => $session->id]) }}">Request Clock Out</a>
@endif
