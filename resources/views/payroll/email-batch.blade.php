@extends('layouts.app')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}?v=4">
<link rel="stylesheet" href="{{ asset('assets/payroll.css') }}?v=2">
<header class="page-header page-header-actions"><h1>Email payslips · {{ $period }}</h1><a class="button button-outline" href="{{ route('payroll.index',['period'=>$period]) }}">Back</a></header>
@include('workflows.alerts')
<section class="panel wf-card">
<div class="wf-toolbar"><strong>{{ $entries->count() }} recipients</strong><span class="row-secondary">Metrotech HRM &lt;noreply@metrotech.id&gt;</span></div>
<p class="wf-rule">Paid, approved payslips awaiting email for this month. Each recipient receives only their own password-protected PDF. Sent, queued and uncertain deliveries are excluded.</p>
@if(!config('payroll.email_enabled'))<p class="wf-warning">Email is disabled. Configure the mail provider and enable Payroll email before sending.</p>@endif
<div class="table-scroll" tabindex="0" aria-label="Payslip recipients"><table class="module-table management-table payroll-email-table"><thead><tr><th>Employee</th><th>Recipient</th><th>Reference</th></tr></thead><tbody>
@forelse($entries as $entry)
@php $p=$entry->payload; @endphp
<tr><td data-label="Employee"><div class="wf-person"><strong>{{ $p['name'] }}</strong><span class="row-secondary">NIK {{ $p['number'] }}</span></div></td><td data-label="Recipient">{{ $p['email'] }}</td><td data-label="Reference">{{ $entry->reference }}</td></tr>
@empty<tr><td colspan="3" class="table-empty">No payslips ready to email.</td></tr>@endforelse
</tbody></table></div>
@if($entries->isNotEmpty() && config('payroll.email_enabled'))
<form method="POST" action="{{ route('payroll.email.batch') }}" class="wf-form">@csrf
<input type="hidden" name="token" value="{{ $token }}">
<label class="wf-check"><input type="checkbox" name="confirmed" value="1" required><span>I have checked these recipients and want to email their payslips.</span></label>
<div class="wf-actions"><button class="button button-primary">Send {{ $entries->count() }} payslips</button></div>
</form>
@endif
</section>
@endsection
