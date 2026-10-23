<?php
namespace App\Domain\Workflows;

use App\Models\{Employee, LeaveCaseAllowance, LeaveRequest, MasterAuditLog, User};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class CaseLeave
{
    public const FIXED = ['marriage'=>3,'child_marriage'=>2,'child_circumcision'=>2,'child_baptism'=>2,
        'paternity_birth'=>2,'paternity_miscarriage'=>2,'bereavement_family'=>2,'bereavement_household'=>1,'menstrual'=>2];
    public static function unit(string $type): string { return isset(self::FIXED[$type]) && $type !== 'menstrual' ? 'working' : 'calendar'; }
    public function find(int $employee, string $type, string $event): ?LeaveCaseAllowance
    {
        return LeaveCaseAllowance::query()->where('employee_id',$employee)->where('type',$type)->whereDate('event_date',$event)->first();
    }
    public function requests(int $employee, string $type, string $event)
    {
        return LeaveRequest::query()->where('employee_id',$employee)->where('type',$type)->whereIn('status',['pending','reviewed','approved'])
            ->where(fn ($q) => $q->whereDate('event_date',$event)->orWhere(fn ($q) => $q->whereNull('event_date')->whereDate('date_from',$event)));
    }
    public function usage(int $employee, string $type, string $event, ?LeaveCaseAllowance $grant, ?int $except = null): array
    {
        $used = (int) ($grant?->opening_used ?? 0); $pending = 0;
        foreach ($this->requests($employee,$type,$event)->when($except,fn ($q) => $q->where('id','!=',$except))->get() as $request) {
            // Legacy requests have no snapshot: conservatively reserve all calendar dates until reviewed again.
            $days = $request->entitlement_dates !== null ? count($request->entitlement_dates) : (int) $request->date_from->diffInDays($request->date_to)+1;
            if ($request->status === 'approved') $used += $days; else $pending += $days;
        }
        $total = $grant?->entitlement ?? self::FIXED[$type] ?? null;
        return ['total'=>$total,'used'=>$used,'pending'=>$pending,'available'=>$total === null ? null : $total-$used-$pending];
    }
    public function dates(Employee $employee, string $type, string $from, string $to): array
    {
        if (self::unit($type) === 'working') return app(AnnualLeave::class)->workDates($employee,$from,$to,LeaveRequest::TYPES[$type]);
        $dates=[];
        for ($date=CarbonImmutable::parse($from);$date->toDateString()<=$to;$date=$date->addDay()) $dates[]=$date->toDateString();
        return $dates;
    }
    public function check(Employee $employee, array $data, ?LeaveRequest $request = null, bool $confirm = false, ?User $actor = null): array
    {
        $type=$data['type']; $event=$data['event_date'] ?? $data['date_from'];
        $grant=$this->find($employee->id,$type,$event);
        $dates=$this->dates($employee,$type,$data['date_from'],$data['date_to']);
        if ($request?->entitlement_dates !== null && $request->entitlement_dates !== $dates) WorkflowGuard::reject('The leave days changed. Withdraw and resubmit the request with the updated roster.');
        if ($type === 'menstrual' && ($data['date_from'] < $event || $data['date_to'] > CarbonImmutable::parse($event)->addDay()->toDateString())) WorkflowGuard::reject('Menstrual leave covers the first and second days. Use the first day as the event date.');
        $usage=$this->usage($employee->id,$type,$event,$grant,$request?->id);
        // Maternity is a calendar-month entitlement, never a fixed 90-day substitute.
        if (!$grant && $type === 'maternity') {
            $first=$this->requests($employee->id,$type,$event)->orderBy('date_from')->first();
            $start=$first?->date_from->toDateString() ?? $data['date_from'];
            $end=CarbonImmutable::parse($start)->addMonthsNoOverflow(3)->subDay()->toDateString();
            if ($data['date_from'] < $start || $data['date_to'] > $end) WorkflowGuard::reject('HR must confirm an extended maternity allowance and supporting doctor reference before these dates can be requested.');
            $usage['total']=(int) CarbonImmutable::parse($start)->diffInDays($end)+1;
            $usage['available']=$usage['total']-$usage['used']-$usage['pending'];
        }
        if ($grant?->period_from && ($data['date_from'] < $grant->period_from->toDateString() || $data['date_to'] > $grant->period_to->toDateString())) WorkflowGuard::reject('The requested dates are outside this event allowance. Ask HR to confirm an extension.');
        if ($usage['available'] !== null && count($dates)>$usage['available']) WorkflowGuard::reject('Insufficient '.strtolower(LeaveRequest::TYPES[$type]).': '.$usage['available'].' '.self::unit($type).' days available for this event; '.count($dates).' requested.');
        if ($confirm && (!$grant || $grant->entitlement === null)) {
            // A review confirms the case duration where the law does not prescribe a fixed day quota.
            $total=$usage['total'] ?? count($dates);
            if ($total < $usage['used']+$usage['pending']+count($dates)) WorkflowGuard::reject('Other requests use this event. HR must set the combined case allowance before review.');
            $grant ??= new LeaveCaseAllowance;
            $grant->fill(['employee_id'=>$employee->id,'type'=>$type,'event_date'=>$event,
                'period_from'=>$type === 'maternity' ? ($start ?? $data['date_from']) : $grant->period_from,'period_to'=>$type === 'maternity' ? ($end ?? $data['date_to']) : $grant->period_to,
                'entitlement'=>$total,'updated_by'=>$actor->id,'supporting_reference'=>$data['supporting_reference'] ?? null,'version'=>$grant->exists ? $grant->version+1 : 1]);
            $grant->save();
            MasterAuditLog::query()->create(['actor_id'=>$actor->id,'entity'=>'leave_case_allowances','record_id'=>$grant->id,'action'=>'review_confirmed',
                'details'=>['after'=>$grant->getAttributes(),'request_id'=>$request?->id]]);
            $usage['total']=$total; $usage['available']=$total-$usage['used']-$usage['pending'];
        }
        if ($actor && !$confirm && $usage['total'] === null) WorkflowGuard::reject('Confirm the case allowance before executive approval.');
        return [...$usage,'dates'=>$dates,'days'=>count($dates),'unit'=>self::unit($type),'event_date'=>$event,
            'requires_confirmation'=>$usage['total'] === null,'grant'=>$grant];
    }
    public function remember(Employee $employee, array $data, array $checked, User $actor): void
    {
        if ($checked['grant']) return;
        $grant=LeaveCaseAllowance::query()->create(['employee_id'=>$employee->id,'type'=>$data['type'],'event_date'=>$checked['event_date'],
            'entitlement'=>$checked['total'],'updated_by'=>$actor->id,
            'period_from'=>$data['type']==='maternity' ? $data['date_from'] : null,
            'period_to'=>$data['type']==='maternity' ? CarbonImmutable::parse($data['date_from'])->addMonthsNoOverflow(3)->subDay()->toDateString() : null]);
        MasterAuditLog::query()->create(['actor_id'=>$actor->id,'entity'=>'leave_case_allowances','record_id'=>$grant->id,
            'action'=>$checked['total']===null ? 'duration_pending' : 'statutory_default','details'=>['after'=>$grant->getAttributes()]]);
    }
    public function save(User $actor, array $data): LeaveCaseAllowance
    {
        abort_unless($actor->hasRole('hr_admin'),403);
        return DB::transaction(function () use ($actor,$data) {
            Employee::query()->lockForUpdate()->findOrFail($data['employee_id']);
            $type=$data['type']; $grant=$this->find($data['employee_id'],$type,$data['event_date']);
            if ((int) ($grant?->version ?? 0)!==(int) $data['version']) WorkflowGuard::reject('This event allowance changed. Reload it before saving.');
            if ($data['entitlement'] < (self::FIXED[$type] ?? 1)) WorkflowGuard::reject('The allowance cannot be below the statutory entitlement.');
            $from=$data['period_from'] ?? null; $to=$data['period_to'] ?? null;
            if (($from && !$to)||($to && !$from)) WorkflowGuard::reject('Provide both allowance dates.');
            if ($type === 'menstrual') { $from=$data['event_date']; $to=CarbonImmutable::parse($from)->addDay()->toDateString(); }
            if (in_array($type,['maternity','miscarriage'],true)) {
                if (!$from || !$to) WorkflowGuard::reject('Specify the medically applicable allowance period.');
                $calendarDays=(int) CarbonImmutable::parse($from)->diffInDays($to)+1;
                if ((int) $data['entitlement'] !== $calendarDays) WorkflowGuard::reject('Medical allowance days must match the confirmed calendar period ('.$calendarDays.' days).');
                $minimumEnd=CarbonImmutable::parse($from)->addMonthsNoOverflow(3)->subDay()->toDateString();
                if ($type === 'maternity' && $to < $minimumEnd) WorkflowGuard::reject('Maternity entitlement must provide at least three calendar months.');
                if (($type === 'miscarriage' || $to > $minimumEnd) && empty($data['supporting_reference'])) WorkflowGuard::reject('Provide the doctor or midwife recommendation reference.');
            }
            if ($from && $this->requests($data['employee_id'],$type,$data['event_date'])->where(fn ($q) => $q->whereDate('date_from','<',$from)->orWhereDate('date_to','>',$to))->exists()) WorkflowGuard::reject('The period must cover all active requests for this event.');
            $grant ??= new LeaveCaseAllowance(['employee_id'=>$data['employee_id'],'type'=>$type,'event_date'=>$data['event_date']]);
            $before=$grant->getAttributes();
            $grant->fill(['period_from'=>$from,'period_to'=>$to,'entitlement'=>$data['entitlement'],'opening_used'=>$data['opening_used'],
                'supporting_reference'=>$data['supporting_reference'] ?? null,'updated_by'=>$actor->id,'version'=>(int) $data['version']+1]);
            if ($this->usage($data['employee_id'],$type,$data['event_date'],$grant)['available']<0) WorkflowGuard::reject('Allowance cannot be lower than used and reserved days.');
            $grant->save();
            MasterAuditLog::query()->create(['actor_id'=>$actor->id,'entity'=>'leave_case_allowances','record_id'=>$grant->id,'action'=>'balance_set',
                'details'=>['before'=>$before,'after'=>$grant->getAttributes(),'reason'=>$data['reason']]]);
            return $grant;
        });
    }
}
