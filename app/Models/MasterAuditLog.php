<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MasterAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['actor_id', 'entity', 'record_id', 'action', 'details'];

    public function actor() { return $this->belongsTo(User::class,'actor_id'); }

    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
