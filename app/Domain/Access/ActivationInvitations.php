<?php

namespace App\Domain\Access;

use App\Jobs\SendActivationEmail;
use App\Models\{Employee, EmployeeAccessInvitation, User};
use App\Support\AccessAudit;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ActivationInvitations
{
    // Call inside the employee transaction: account, invitation and database job
    // commit together. Network delivery is exclusively the worker's responsibility.
    public function provision(Employee $employee): void
    {
        if (!$employee->is_active || $employee->user_id) return;
        if (User::where('email', $employee->work_email)->exists()) {
            throw ValidationException::withMessages(['work_email' => 'This email already belongs to a login account. Resolve the conflict in User Access first.']);
        }
        $user = User::create(['name'=>$employee->full_name, 'email'=>$employee->work_email,
            'password'=>Str::random(80), 'role'=>'employee', 'is_active'=>false]);
        $employee->user_id=$user->id;
        $employee->save();
        AccessAudit::record($user, 'created');
        $this->issue($user);
    }

    public function issue(User $user): string
    {
        $secret = bin2hex(random_bytes(32));
        EmployeeAccessInvitation::updateOrCreate(['user_id'=>$user->id], [
            'token_hash'=>hash('sha256', $secret), 'expires_at'=>now()->addHours(24), 'used_at'=>null,
            'delivery_status'=>'queued', 'delivery_updated_at'=>now(),
        ]);
        // This queue uses the same database/transaction and an encrypted payload.
        Queue::connection('payroll')->push(new SendActivationEmail($user->id, $secret, $user->email), '', 'notifications');
        return route('access.activate.show', ['token'=>$secret]);
    }
}
