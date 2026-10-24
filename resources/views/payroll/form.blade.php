@extends('layouts.app')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}?v=3">
<link rel="stylesheet" href="{{ asset('assets/payroll.css') }}?v=1">
<header class="page-header page-header-actions"><h1>{{ $entry ? 'Edit draft' : 'Create payroll' }}</h1><a class="button button-outline" href="{{ $entry ? route('payroll.show',$entry) : route('payroll.index') }}">Back</a></header>
@include('workflows.alerts')
<form method="POST" action="{{ $entry ? route('payroll.update',$entry) : route('payroll.store') }}" class="panel wf-card wf-form" data-payroll-editor autocomplete="off">@csrf
@if($entry)@method('PATCH')<input type="hidden" name="version" value="{{ $entry->version }}"><div class="wf-person"><strong>{{ $entry->employee->full_name }}</strong><span class="row-secondary">NIK {{ $entry->employee->employee_number }} · {{ $entry->period }}</span></div>
@else
<div class="form-grid"><div class="field"><label for="payroll-employee">Employee</label><select id="payroll-employee" name="employee_id" required><option value="">Choose employee</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->full_name }} · {{ $employee->employee_number }}</option>@endforeach</select></div><div class="field"><label for="payroll-month">Month</label><input id="payroll-month" name="period" type="month" value="{{ now('Asia/Jakarta')->format('Y-m') }}" required></div></div>
@endif
<div class="payroll-section-head"><h2>Components</h2><span class="row-secondary">IDR · whole rupiah</span></div>
<div data-payroll-lines>
@foreach($entry?->payload['lines'] ?? [['kind'=>'income','label'=>'Basic salary','amount'=>'']] as $i=>$line)
<div class="payroll-line" data-payroll-line><div class="field"><label for="kind-{{ $i }}">Type</label><select id="kind-{{ $i }}" name="lines[{{ $i }}][kind]"><option value="income" @selected($line['kind']==='income')>Income</option><option value="deduction" @selected($line['kind']==='deduction')>Deduction</option></select></div><div class="field"><label for="label-{{ $i }}">Component</label><input id="label-{{ $i }}" name="lines[{{ $i }}][label]" value="{{ $line['label'] }}" maxlength="100" required></div><div class="field"><label for="amount-{{ $i }}">Amount</label><input id="amount-{{ $i }}" name="lines[{{ $i }}][amount]" type="number" min="1" max="999999999" step="1" inputmode="numeric" value="{{ $line['amount'] }}" required></div><button type="button" class="button button-ghost" data-remove-line aria-label="Remove component">@include('partials.icon',['name'=>'close'])</button></div>
@endforeach
</div>
<button type="button" class="button button-outline" data-add-line>Add component</button>
<div class="payroll-net"><span>Estimated take home pay</span><output data-payroll-net aria-live="polite">—</output></div>
<details class="wf-inline-help"><summary>Calculation notes</summary><p class="wf-rule">Enter salary, allowances and approved deductions manually. Tax, BPJS, overtime and attendance deductions are not calculated automatically. Amounts are reviewed by Executive before payment.</p></details>
<div class="wf-actions"><button class="button button-primary">Save draft</button><a class="button button-outline" href="{{ route('payroll.index') }}">Cancel</a></div>
</form>
<template id="payroll-line-template"><div class="payroll-line" data-payroll-line><div class="field"><label data-for="kind">Type</label><select data-field="kind"><option value="income">Income</option><option value="deduction">Deduction</option></select></div><div class="field"><label data-for="label">Component</label><input data-field="label" maxlength="100" required></div><div class="field"><label data-for="amount">Amount</label><input data-field="amount" type="number" min="1" max="999999999" step="1" inputmode="numeric" required></div><button type="button" class="button button-ghost" data-remove-line aria-label="Remove component">@include('partials.icon',['name'=>'close'])</button></div></template>
<script defer src="{{ asset('assets/payroll.js') }}?v=1"></script>
@endsection
