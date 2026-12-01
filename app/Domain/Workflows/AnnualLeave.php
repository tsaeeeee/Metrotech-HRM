<?php
namespace App\Domain\Workflows;

use App\Models\{Employee, LeaveAllowance, LeaveRequest, RosterDayMark, ShiftAssignment};
use Carbon\CarbonImmutable;

final class AnnualLeave
{
    public function allowance(Employee $employee, string $date): ?LeaveAllowance
    {
        $existing = LeaveAllowance::query()->where('employee_id', $employee->id)
            ->whereDate('period_from', '<=', $date)->whereDate('period_to', '>=', $date)->first();
        if ($existing || !config('company_policy.enabled')) return $existing;
        // A virtual baseline is read-only and never competes with a legacy non-calendar allowance.
        $day = CarbonImmutable::parse($date,'Asia/Jakarta');
        if ($date < '2026-11-01' || !$employee->employment_started_on
            || $date < $employee->employment_started_on->addYearNoOverflow()->toDateString()) return null;
        $from = $day->startOfYear()->toDateString(); $to = $day->endOfYear()->toDateString();
        if (LeaveAllowance::where('employee_id',$employee->id)->whereDate('period_from','<=',$to)->whereDate('period_to','>=',$from)->exists()) return null;
        return new LeaveAllowance(['employee_id'=>$employee->id,'period_from'=>$from,'period_to'=>$to,
            'entitlement'=>12,'carryover'=>0,'opening_used'=>0,'version'=>0,'legacy_reviewed'=>false]);
    }
    public function usage(LeaveAllowance $allowance, ?int $except = null): array
    {
        $used = (int) $allowance->opening_used; $pending = 0; $unknown = 0;
        $requests = LeaveRequest::query()->where('employee_id', $allowance->employee_id)->where('type','annual')
            ->whereIn('status',['pending','reviewed','approved'])->when($except, fn ($q) => $q->where('id','!=',$except))
            ->whereDate('date_from','<=',$allowance->period_to->toDateString())->whereDate('date_to','>=',$allowance->period_from->toDateString())->get();
        foreach ($requests as $request) {
            $dates = $request->annual_work_dates;
            if ($dates === null) {
                $ids = array_column($request->schedule_backup ?? [], 'id');
                $dates = ($request->status === 'approved'
                    ? ShiftAssignment::query()->whereIn('id',$ids)
                    : ShiftAssignment::query()->where('employee_id',$request->employee_id)->where('status','scheduled')
                        ->whereDate('work_date','>=',$request->date_from->toDateString())->whereDate('work_date','<=',$request->date_to->toDateString()))
                    ->get()->map(fn ($s) => $s->work_date->toDateString())->unique()->values()->all();
                // A partial legacy roster is not proof that unrecorded days were days off.
                $off = RosterDayMark::query()->where('employee_id',$request->employee_id)->whereIn('mark',['off','oncall'])
                    ->whereDate('work_date','>=',$request->date_from->toDateString())->whereDate('work_date','<=',$request->date_to->toDateString())
                    ->get()->map(fn ($m) => $m->work_date->toDateString())->all();
                for ($date = $request->date_from; $date->lessThanOrEqualTo($request->date_to); $date = $date->addDay()) {
                    if (!in_array($date->toDateString(),$dates,true) && !in_array($date->toDateString(),$off,true)) { $unknown++; break; }
                }
            }
            $count = count(array_filter($dates, fn ($date) => $date >= $allowance->period_from->toDateString() && $date <= $allowance->period_to->toDateString()));
            if ($request->status === 'approved') $used += $count; else $pending += $count;
        }
        $total = (int) $allowance->entitlement + (int) $allowance->carryover;
        return ['total'=>$total,'used'=>$used,'pending'=>$pending,'available'=>$total-$used-$pending,'unknown'=>$unknown];
    }
    public function workDates(Employee $employee, string $from, string $to, string $label = 'Annual leave'): array
    {
        $shifts = ShiftAssignment::query()->where('employee_id',$employee->id)->where('status','scheduled')
            ->whereDate('work_date','>=',$from)->whereDate('work_date','<=',$to)->get();
        $working = $shifts->map(fn ($s) => $s->work_date->toDateString())->unique()->sort()->values()->all();
        $off = RosterDayMark::query()->where('employee_id',$employee->id)->whereIn('mark',['off','oncall'])
            ->whereDate('work_date','>=',$from)->whereDate('work_date','<=',$to)->get()->map(fn ($m) => $m->work_date->toDateString())->all();
        for ($date = CarbonImmutable::parse($from); $date->toDateString() <= $to; $date = $date->addDay()) {
            if (!in_array($date->toDateString(), $working, true) && !in_array($date->toDateString(),$off,true)) WorkflowGuard::reject('Complete the roster for '.$date->format('d M Y').' first (shift, OFF or ONCALL). '.$label.' counts working days.');
        }
        if (!$working) WorkflowGuard::reject('The selected dates contain no scheduled working days.');
        return $working;
    }
    public function check(Employee $employee, string $from, string $to, ?LeaveRequest $request = null): array
    {
        if (!$employee->employment_started_on) WorkflowGuard::reject('HR must enter the employment start date before annual leave can be calculated.');
        $allowance = $this->allowance($employee,$from);
        if ($from < $employee->employment_started_on->toDateString() ||
            ($from < $employee->employment_started_on->addYearNoOverflow()->toDateString() && !(config('company_policy.enabled') && $allowance?->advance_ref)))
            WorkflowGuard::reject('Annual leave starts after 12 months unless HR records written advance authorization.');
        if (!$allowance || $allowance->period_to->toDateString() < $to) WorkflowGuard::reject('HR must set an allowance covering these dates. Split a request that crosses allowance periods.');
        if (!$request && config('company_policy.enabled') && $from < CarbonImmutable::today('Asia/Jakarta')->addDays(7)->toDateString())
            WorkflowGuard::reject('Submit planned annual leave at least 7 calendar days in advance. Use the appropriate sick or emergency type when applicable.');
        $dates = $this->workDates($employee,$from,$to);
        if ($request?->annual_work_dates !== null && $dates !== $request->annual_work_dates) WorkflowGuard::reject('The working days changed after this request. Withdraw and resubmit it with the updated roster.');
        $usage = $this->usage($allowance,$request?->id);
        if ($usage['unknown'] && !$allowance->legacy_reviewed) WorkflowGuard::reject('HR must reconcile earlier annual leave without a roster in the opening balance.');
        if (count($dates) > $usage['available']) WorkflowGuard::reject('Insufficient annual leave: '.$usage['available'].' working days available; '.count($dates).' requested.');
        return ['dates'=>$dates,'days'=>count($dates),'available'=>$usage['available'],'period_from'=>$allowance->period_from->toDateString(),'period_to'=>$allowance->period_to->toDateString()];
    }
}
