<?php
namespace App\Domain\Payroll;

use App\Models\{Employee, PayrollEntry, User, WeeklyTimesheet};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PayrollManager
{
    public static function reject(string $message): never { throw ValidationException::withMessages(['payroll'=>$message]); }

    public function canView(User $user, PayrollEntry $entry): bool
    {
        return $user->is_active && (in_array($user->role, ['hr_admin','executive'], true)
            || (in_array($user->role, ['employee','team_lead'], true) && $entry->status === 'paid' && $user->employee?->id === $entry->employee_id));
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
        abort_unless($actor->hasRole(in_array($action, ['approve','return'], true) ? 'executive' : 'hr_admin'), 403);
        $this->mutate($entry, $data['version'], $actor, $action, function ($locked) use ($actor, $data, $action) {
            $payload = $locked->payload;
            if ($action === 'submit') {
                if ($locked->status !== 'draft') self::reject('Only a draft can be submitted.');
                if (!$locked->employee->is_active) self::reject('Employee is inactive.');
                // Refresh employee identity and recipient before the immutable approval snapshot.
                $prepared = $payload['form_actors']['prepared'] ?? ['name'=>User::find($locked->created_by)?->name ?? '-', 'at'=>$locked->created_at->toIso8601String()];
                $payload = $this->payload($locked->employee, $payload['lines']);
                $payload['form_actors'] = ['prepared'=>$prepared, 'reviewed'=>['name'=>$actor->name, 'at'=>now()->toIso8601String()]];
                $payload['timesheets'] = $this->timesheets($locked);
                $locked->status = 'submitted';
            } elseif ($action === 'approve' || $action === 'return') {
                if ($locked->status !== 'submitted') self::reject('This payroll is not awaiting approval.');
                if ($actor->id === $locked->created_by || $actor->employee?->id === $locked->employee_id) self::reject('You cannot approve or return your own payroll.');
                $locked->status = $action === 'approve' ? 'approved' : 'draft';
                if ($action === 'approve') {
                    $locked->approved_by = $actor->id; $locked->approved_at = now();
                    $payload['form_actors']['approved'] = ['name'=>$actor->name, 'at'=>$locked->approved_at->toIso8601String()];
                }
            } elseif ($action === 'paid') {
                if ($locked->status !== 'approved') self::reject('Executive approval is required before payment confirmation.');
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

    // Only approved snapshots are referenced. Clip at logical work dates, including boundary weeks.
    public function timesheets(PayrollEntry $entry): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $entry->period, 'Asia/Jakarta');
        return WeeklyTimesheet::where('employee_id', $entry->employee_id)->where('status','approved')
            ->whereDate('week_start','>=',$start->subDays(6)->toDateString())->whereDate('week_start','<=',$start->endOfMonth()->toDateString())
            ->orderBy('week_start')->get()->map(function ($sheet) use ($entry) {
                $rows = collect($sheet->snapshot)->filter(fn ($row) => str_starts_with($row['date'], $entry->period));
                return ['id'=>$sheet->id, 'team_id'=>$sheet->team_id, 'week'=>$sheet->week_start->toDateString(), 'version'=>$sheet->version,
                    'minutes'=>(int) $rows->sum(fn ($row) => $row['correction']['minutes'] ?? $row['minutes']), 'days'=>$rows->whereNotNull('shift_id')->count()];
            })->all();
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
