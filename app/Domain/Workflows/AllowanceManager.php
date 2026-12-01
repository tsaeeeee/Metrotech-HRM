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
            $refs = [];
            if (config('company_policy.enabled')) {
                if (!$allowance && $from->format('m-d') !== '01-01') WorkflowGuard::reject('Annual balances run from 1 January through 31 December.');
                if (!in_array((int) $data['entitlement'],[12,15],true)) WorkflowGuard::reject('Set 12 days, or 15 after a documented evaluation.');
                foreach (['evaluation_ref','carryover_ref','advance_ref'] as $key) $refs[$key] = trim((string) ($data[$key] ?? '')) ?: null;
                if ((int) $data['entitlement'] === 15 && !$refs['evaluation_ref']) WorkflowGuard::reject('Enter the approved annual evaluation reference for 15 days.');
                if ($data['carryover'] > 0 && !$refs['carryover_ref']) WorkflowGuard::reject('Carryover requires written supervisor authorization for company needs.');
                if ($allowance?->advance_ref && !$refs['advance_ref'] && LeaveRequest::where('employee_id',$employee->id)
                    ->where('type','annual')->whereIn('status',['pending','reviewed','approved'])
                    ->whereDate('date_from','>=',$from->toDateString())->whereDate('date_from','<=',$data['period_to'])
                    ->whereDate('date_from','<',$employee->employment_started_on?->addYearNoOverflow()?->toDateString() ?? '9999-12-31')->exists())
                    WorkflowGuard::reject('Recorded leave relies on the advance authorization.');
            }
            $allowance ??= new LeaveAllowance(['employee_id'=>$employee->id,'period_from'=>$data['period_from'],'period_to'=>$data['period_to']]);
            $before = $allowance->getAttributes();
            $allowance->fill([...$refs,'entitlement'=>$data['entitlement'],'carryover'=>$data['carryover'],'opening_used'=>$data['opening_used'],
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
