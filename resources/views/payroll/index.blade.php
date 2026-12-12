@extends('layouts.app')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}?v=3">
<link rel="stylesheet" href="{{ asset('assets/payroll.css') }}?v=1">
<header class="page-header page-header-actions"><h1>Payroll</h1>@if(auth()->user()->hasRole('hr_admin'))<div class="wf-actions">@if($period !== 'all')<a class="button button-outline" href="{{ route('payroll.email.preview',['period'=>$period]) }}">Email payslips</a>@endif<a class="button button-primary" href="{{ route('payroll.create') }}">Create payroll</a></div>@endif</header>
@include('workflows.alerts')
<section class="panel records-panel">
<div class="wf-toolbar"><form method="GET" class="payroll-filters" data-payroll-filter>
<div class="field"><label for="payroll-period">Month</label><input id="payroll-period" name="period" type="month" value="{{ $period === 'all' ? '' : $period }}"></div>
@if($manager)<div class="field"><label for="payroll-status">Status</label><select id="payroll-status" name="status"><option value="">All statuses</option>@foreach(['draft','submitted','approved','paid','void'] as $status)<option value="{{ $status }}" @selected(request('status')===$status)>{{ ucfirst($status) }}</option>@endforeach</select></div>@endif
<noscript><button class="button button-outline">View</button></noscript></form></div>
<div class="table-scroll" tabindex="0" role="region" aria-label="Payroll records"><table class="module-table management-table"><thead><tr><th>{{ $manager ? 'Employee' : 'Period' }}</th><th>Income</th><th>Deductions</th><th>Take home pay</th><th>Status</th>@if($manager)<th>Email</th>@endif<th></th></tr></thead><tbody>
@forelse($entries as $entry)
@php $p=$entry->payload; @endphp
<tr><td><div class="wf-person"><strong>{{ $manager ? $p['name'] : $entry->period }}</strong><span class="row-secondary">{{ $manager ? 'NIK '.$p['number'] : $p['name'] }}</span></div></td><td>Rp {{ number_format($p['income'],0,',','.') }}</td><td>Rp {{ number_format($p['deductions'],0,',','.') }}</td><td><strong>Rp {{ number_format($p['net'],0,',','.') }}</strong></td><td><span class="status {{ $entry->status==='paid' ? 'status-ok' : '' }}">{{ ucfirst($entry->status) }}</span></td>@if($manager)<td>{{ $entry->status === 'paid' ? ucfirst($entry->delivery_status) : '—' }}</td>@endif<td><a class="button button-outline" href="{{ route('payroll.show',$entry) }}">{{ $manager ? 'Open' : 'View slip' }}</a></td></tr>
@empty<tr><td colspan="{{ $manager ? 7 : 6 }}" class="table-empty">{{ $manager ? 'No payroll records for this month.' : 'No paid payslips for this month.' }}</td></tr>@endforelse
</tbody></table></div></section><div class="wf-pagination">{{ $entries->links() }}</div>
<script defer src="{{ asset('assets/payroll.js') }}?v=1"></script>
@endsection
