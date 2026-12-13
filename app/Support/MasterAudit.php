<?php

namespace App\Support;

use App\Models\MasterAuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

final class MasterAudit
{
    public static function record(Model $model, string $action, array $before = []): void
    {
        $after = $model->getAttributes();
        unset($after['created_at'], $after['updated_at']);
        unset($before['created_at'], $before['updated_at']);

        if ($model instanceof \App\Models\Employee) {
            foreach ($model->getHidden() as $field) {
                unset($before[$field], $after[$field]);
            }
        }

        MasterAuditLog::query()->create([
            'actor_id' => Auth::id(),
            'entity' => $model->getTable(),
            'record_id' => $model->getKey(),
            'action' => $action,
            'details' => ['before' => $before, 'after' => $after],
        ]);
    }
}
