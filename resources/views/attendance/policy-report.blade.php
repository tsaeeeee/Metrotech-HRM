@extends('layouts.app')
@section('content')
<header class="page-header"><h1>Monthly operations report</h1></header>
<form method="GET"><label>Report month <input type="month" name="month" required value="{{ $month }}"></label> <button class="button button-outline">View</button></form>
<section class="panel"><div class="table-scroll"><table class="module-table"><thead><tr><th>Employee</th><th>Days / clock-ins / late</th><th>Effective hours</th><th>Approved leave</th><th>Operational requests</th><th>Verified extra work</th></tr></thead><tbody>
@forelse($people as $p)
@php
$s=$sessions->get($p->id); $ls=$leaves->get($p->id,collect()); $cs=$cases->get($p->id,collect());
$extra=$cs->whereIn('kind',['rest_work','oncall'])->where('status','approved');
$annual=$ls->where('type','annual'); $days=$annual->flatMap(fn ($l)=>$l->annual_work_dates ?? [])->filter(fn ($date)=>$date >= $start && $date <= $end)->unique()->count();
@endphp
<tr><td>{{ $p->full_name }}<br>{{ $p->employee_number }}</td><td>{{ $s->present_days ?? 0 }} / {{ $s->sessions ?? 0 }} / {{ $s->late ?? 0 }}</td>
<td>{{ number_format(($s->effective ?? 0)/60,2) }} @if($s?->unmeasured)<small>({{ $s->unmeasured }} unmeasured)</small>@endif</td>
<td>{{ $days }} annual working days · {{ $ls->where('type','!=','annual')->count() }} other requests @if($annual->contains(fn ($l)=>$l->annual_work_dates === null)) · legacy dates unverified @endif</td>
<td>{{ $cs->where('status','approved')->count() }} approved · {{ $cs->whereIn('status',['pending','reviewed'])->count() }} open</td>
<td>{{ number_format($extra->where('kind','rest_work')->sum(fn ($c)=>$c->activities->whereNotNull('verified_by')->sum('minutes'))/60,2) }} h rest · {{ number_format($extra->where('kind','oncall')->sum(fn ($c)=>$c->activities->whereNotNull('verified_by')->sum('minutes'))/60,2) }} h on-call</td></tr>
@empty<tr><td colspan="6">No records this month.</td></tr>@endforelse
</tbody></table></div></section>{{ $people->links() }}
<p>Attendance and hours follow the local clock-in date. Leave and requests follow the roster date. Standby contributes no actual work hours. Unmeasured sessions have no recorded effective-hour total.</p>
@endsection
