<?php
namespace App\Domain\Workflows;

use App\Models\{Employee, LeaveAllowance, LeaveRequest, MasterAuditLog, User};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class AllowanceManager
{
    public function save(User $actor, array $data): LeaveAllowance
    {
        abort_unless($actor->hasRole('hr_admin'), 403);
        return DB::transaction(function () use ($actor, $data) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($data['employee_id']);
            $from = CarbonImmutable::parse($data['period_from']);
            if ($data['period_to'] !== $from->addYearNoOverflow()->subDay()->toDateString()) WorkflowGuard::reject('Use a full annual allowance period (12 months).');
            $allowance = LeaveAllowance::query()->where('employee_id',$employee->id)->whereDate('period_from',$data['period_from'])->lockForUpdate()->first();
            if ((int) ($allowance?->version ?? 0) !== (int) $data['version']) WorkflowGuard::reject('This allowance changed. Refresh the balance table before saving.');
            if ($allowance && $allowance->period_to->toDateString() !== $data['period_to']) WorkflowGuard::reject('An existing allowance period cannot be moved.');
            if (LeaveAllowance::query()->where('employee_id',$employee->id)->when($allowance,fn ($q) => $q->where('id','!=',$allowance->id))
                ->whereDate('period_from','<=',$data['period_to'])->whereDate('period_to','>=',$data['period_from'])->exists()) WorkflowGuard::reject('Allowance periods cannot overlap.');
            $allowance ??= new LeaveAllowance(['employee_id'=>$employee->id,'period_from'=>$data['period_from'],'period_to'=>$data['period_to']]);
            $before = $allowance->getAttributes();
            $allowance->fill(['entitlement'=>$data['entitlement'],'carryover'=>$data['carryover'],'opening_used'=>$data['opening_used'],
                'legacy_reviewed'=>$data['legacy_reviewed'] ?? false,'updated_by'=>$actor->id,'version'=>(int) $data['version']+1]);
            $usage = app(AnnualLeave::class)->usage($allowance);
            if ($usage['available'] < 0) WorkflowGuard::reject('Allowance cannot be lower than recorded usage and pending requests.');
            $allowance->save();
            MasterAuditLog::query()->create(['actor_id'=>$actor->id,'entity'=>'leave_allowances','record_id'=>$allowance->id,'action'=>'balance_set',
                'details'=>['before'=>$before,'after'=>$allowance->getAttributes(),'reason'=>$data['reason']]]);
            return $allowance;
        });
    }
    public static function guardEmploymentDate(Employee $employee, ?string $date): void
    {
        if ($date === $employee->employment_started_on?->toDateString()) return;
        $active = LeaveRequest::query()->where('employee_id',$employee->id)->where('type','annual')->whereIn('status',['pending','reviewed','approved']);
        if ($active->exists() && (!$date || (clone $active)->whereDate('date_from','<',CarbonImmutable::parse($date)->addYearNoOverflow()->toDateString())->exists())) {
            WorkflowGuard::reject('This start date would invalidate recorded annual leave. Reconcile the leave records first.');
        }
    }
}
