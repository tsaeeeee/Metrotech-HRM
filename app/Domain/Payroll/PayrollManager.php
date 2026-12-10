<?php
namespace App\Domain\Payroll;

use App\Models\{Employee, PayrollEntry, User};
use Illuminate\Support\Facades\DB;
use App\Domain\Workflows\WorkflowAccess;
use Illuminate\Validation\ValidationException;

final class PayrollManager
{
    public static function reject(string $message): never { throw ValidationException::withMessages(['payroll'=>$message]); }

    public function canView(User $user, PayrollEntry $entry): bool
    {
        return WorkflowAccess::active($user) && (in_array($user->role, ['hr_admin','executive'], true)
            || ($entry->status === 'paid' && WorkflowAccess::own($user, $entry->employee_id))
            || ($entry->team_id && $entry->submitted_by && !WorkflowAccess::own($user, $entry->employee_id)
                && WorkflowAccess::managedTeams($user)->whereKey($entry->team_id)->exists()));
    }

    public function canDecide(User $user, PayrollEntry $entry): bool
    {
        return $entry->status === 'submitted' && $user->id !== $entry->created_by
            && WorkflowAccess::decide($user, $entry->employee_id, $entry->team_id, null, $entry->submitted_by);
    }

    public function scope($query, User $user): void
    {
        if (!WorkflowAccess::active($user)) { $query->whereRaw('1 = 0'); return; }
        if (in_array($user->role,['hr_admin','executive'],true)) return;
        $query->where(fn ($q) => $q->where(fn ($own) => $own->where('employee_id',$user->employee?->id ?? 0)->where('status','paid'))
            ->orWhere(fn ($team) => $team->where('employee_id','!=',$user->employee?->id ?? 0)->whereNotNull('submitted_by')
                ->whereIn('team_id',WorkflowAccess::managedTeams($user)->select('teams.id'))));
    }

    public function create(User $actor, array $data): PayrollEntry
    {
        abort_unless($actor->hasRole('hr_admin'), 403);
        return DB::transaction(function () use ($actor, $data) {
            $employee = Employee::query()->where('is_active', true)->findOrFail($data['employee_id']);
            if (PayrollEntry::where('employee_id', $employee->id)->where('period', $data['period'])->exists()) self::reject('Payroll already exists for this employee and month.');
            $entry = PayrollEntry::create(['employee_id'=>$employee->id, 'period'=>$data['period'], 'created_by'=>$actor->id,
                'payload'=>[...$this->payload($employee, $data['lines']), 'form_actors'=>['prepared'=>['name'=>$actor->name,'at'=>now()->toIso8601String()]]], 'status'=>'draft', 'version'=>1]);
            $this->event($entry, $actor, 'created');
            return $entry;
        });
    }

    public function edit(User $actor, PayrollEntry $entry, array $data): void
    {
        abort_unless($actor->hasRole('hr_admin'), 403);
        $this->mutate($entry, $data['version'], $actor, 'updated', function ($locked) use ($data) {
            if ($locked->status !== 'draft') self::reject('Only a draft can be edited.');
            $locked->payload = [...$this->payload($locked->employee, $data['lines']), 'form_actors'=>['prepared'=>$locked->payload['form_actors']['prepared'] ?? null]];
        });
    }

    private function payload(Employee $employee, array $lines): array
    {
        $income = $deductions = 0;
        $items = [];
        foreach ($lines as $line) {
            $amount = (int) $line['amount'];
            $items[] = ['kind'=>$line['kind'], 'label'=>trim($line['label']), 'amount'=>$amount];
            if ($line['kind'] === 'income') $income += $amount; else $deductions += $amount;
        }
        if ($income <= 0 || $deductions > $income) self::reject('Income must be positive and deductions cannot exceed income.');
        return ['name'=>$employee->full_name, 'number'=>$employee->employee_number, 'email'=>$employee->work_email,
            'department'=>$employee->position?->department?->name, 'position'=>$employee->position?->name, 'lines'=>$items, 'income'=>$income, 'deductions'=>$deductions, 'net'=>$income-$deductions];
    }

    public function transition(User $actor, PayrollEntry $entry, array $data): void
    {
        $action = $data['action'];
        abort_unless(in_array($action, ['approve','return'], true) ? $this->canDecide($actor,$entry) : $actor->hasRole('hr_admin'), 403);
        $this->mutate($entry, $data['version'], $actor, $action, function ($locked) use ($actor, $data, $action) {
            $payload = $locked->payload;
            if ($action === 'submit') {
                if ($locked->status !== 'draft') self::reject('Only a draft can be submitted.');
                if (!$locked->employee->is_active) self::reject('Employee is inactive.');
                $team = $locked->employee->currentMembership()->with('team')->first()?->team;
                if (!$team?->is_active) self::reject('Assign the employee to an active team before submitting payroll.');
                if (!WorkflowAccess::approvers($team->id,$locked->employee_id,$actor->id)->where('id','!=',$locked->created_by)->exists()) self::reject('Assign another active Team Leader or Group Leader for this team before submitting payroll.');
                $locked->team_id = $team->id;
                $locked->submitted_by = $actor->id;
                // Refresh employee identity and recipient before the immutable approval snapshot.
                $prepared = $payload['form_actors']['prepared'] ?? ['name'=>User::find($locked->created_by)?->name ?? '-', 'at'=>$locked->created_at->toIso8601String()];
                $payload = $this->payload($locked->employee, $payload['lines']);
                $payload['form_actors'] = ['prepared'=>$prepared, 'reviewed'=>['name'=>$actor->name, 'at'=>now()->toIso8601String()]];
                $locked->status = 'submitted';
            } elseif ($action === 'approve' || $action === 'return') {
                abort_unless($this->canDecide($actor,$locked),403);
                if (!$locked->employee->is_active || (int)$locked->employee->currentMembership()->value('team_id') !== (int)$locked->team_id) self::reject('Employee or team changed. Ask HR to withdraw and resubmit this payroll.');
                if ($actor->id === $locked->created_by || $actor->employee?->id === $locked->employee_id) self::reject('You cannot approve or return your own payroll.');
                $locked->status = $action === 'approve' ? 'approved' : 'draft';
                if ($action === 'approve') {
                    $locked->approved_by = $actor->id; $locked->approved_at = now();
                    $payload['form_actors']['approved'] = ['name'=>$actor->name, 'at'=>$locked->approved_at->toIso8601String()];
                }
            } elseif ($action === 'paid') {
                if ($locked->status !== 'approved') self::reject('Team Leader or Group Leader approval is required before payment confirmation.');
                $payload['payment_date'] = $data['payment_date'];
                $payload['payment_reference'] = $data['payment_reference'];
                $payload['pdf_password'] = bin2hex(random_bytes(10));
                $locked->paid_at = now();
                $locked->status = 'paid';
            } elseif ($action === 'withdraw') {
                if ($locked->status !== 'submitted') self::reject('Only a submitted payroll can be withdrawn.');
                $locked->status = 'draft';
            } elseif ($action === 'void') {
                if (!in_array($locked->status, ['draft','approved'], true)) self::reject('Only a draft or unpaid approved payroll can be voided.');
                $locked->status = 'void';
            } elseif ($action === 'reopen') {
                if ($locked->status !== 'void') self::reject('Only a void payroll can be reopened.');
                $locked->status = 'draft';
                $locked->approved_at = $locked->approved_by = null;
                unset($payload['form_actors']['approved'], $payload['form_actors']['reviewed']);
            }
            $locked->payload = $payload;
        }, $data['note'] ?? null);
    }

    public function mutate(PayrollEntry $entry, int $version, User $actor, string $action, callable $change, ?string $note = null): PayrollEntry
    {
        return DB::transaction(function () use ($entry, $version, $actor, $action, $change, $note) {
            // Atomic compare-and-swap acquires SQLite's write lock before reading state.
            $claimed = PayrollEntry::whereKey($entry->id)->where('version',$version)->update(['version'=>DB::raw('version + 1')]);
            if (!$claimed) self::reject('This payroll changed. Reload the page before continuing.');
            $locked = PayrollEntry::findOrFail($entry->id);
            $change($locked);
            $locked->save();
            $this->event($locked, $actor, $action, $note);
            return $locked;
        }, 3);
    }

    private function event(PayrollEntry $entry, User $actor, string $action, ?string $note = null): void
    {
        $entry->events()->create(['actor_id'=>$actor->id, 'action'=>$action, 'note'=>$note, 'version'=>$entry->version]);
    }
}
