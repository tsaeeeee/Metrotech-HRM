<div class="table-scroll" tabindex="0" aria-label="Leave balances per event"><table class="module-table management-table"><thead><tr><th>Employee</th><th>Event / case</th><th>Allowance</th><th>Used</th><th>Pending</th><th>Available</th>@if(auth()->user()->hasRole('hr_admin'))<th></th>@endif</tr></thead><tbody>
@forelse($cases as $case)
@php
    $usage=app(\App\Domain\Workflows\CaseLeave::class)->usage($case->employee_id,$case->type,$case->event_date->toDateString(),$case);
    $edit=['type'=>$case->type,'employee_id'=>$case->employee_id,'event_date'=>$case->event_date->toDateString(),'version'=>$case->version,
        'period_from'=>$case->period_from?->toDateString() ?? '', 'period_to'=>$case->period_to?->toDateString() ?? '',
        'entitlement'=>$case->entitlement,'opening_used'=>$case->opening_used,'supporting_reference'=>$case->supporting_reference ?? ''];
@endphp
<tr><td><div class="wf-person"><strong>{{ $case->employee->full_name }}</strong><span class="row-secondary">NIK {{ $case->employee->employee_number }}</span></div></td><td>{{ $case->event_date->format('d M Y') }}</td><td>{{ $usage['total'] === null ? 'Awaiting duration' : $usage['total'].' '.\App\Domain\Workflows\CaseLeave::unit($case->type).' days' }}</td><td>{{ $usage['used'] }}</td><td>{{ $usage['pending'] }}</td><td><strong>{{ $usage['available'] ?? '—' }}</strong></td>@if(auth()->user()->hasRole('hr_admin'))<td><button type="button" class="button button-outline" data-allowance="{{ json_encode($edit) }}">Edit balance</button></td>@endif</tr>
@empty<tr><td colspan="7" class="table-empty">No confirmed event allowances. Request leave to check the statutory entitlement or submit a duration for review.</td></tr>@endforelse
</tbody></table></div>
@if(auth()->user()->hasRole('hr_admin'))
<div class="wf-case-create"><button type="button" class="button button-outline" data-new-allowance="{{ $balanceType }}">Add event allowance</button></div>
@endif
