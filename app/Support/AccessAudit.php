<?php

namespace App\Support;

use App\Models\MasterAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

final class AccessAudit
{
    /**
     * Never use MasterAudit::record(User) here: its raw attributes include password hashes.
     */
    public static function record(User $user, string $action, array $before = []): void
    {
        MasterAuditLog::query()->create([
            'actor_id' => Auth::id(),
            'entity' => 'users',
            'record_id' => $user->id,
            'action' => $action,
            'details' => [
                'before' => $before,
                'after' => [
                    'employee_id' => $user->employee?->id,
                    'role' => $user->role,
                    'is_active' => (bool) $user->is_active,
                ],
            ],
        ]);
    }
}
