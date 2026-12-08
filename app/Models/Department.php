<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class Department extends Model
{
    protected $fillable = ['division_id', 'code', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function division(): BelongsTo { return $this->belongsTo(Division::class); }

    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }
}
