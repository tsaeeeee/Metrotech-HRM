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

    protected static function booted(): void
    {
        static::creating(function (Department $department): void {
            // Keep internal legacy importers/factories compatible while HR
            // creates new departments explicitly under a selected division.
            if (!$department->division_id) {
                $department->division_id = Division::firstOrCreate(
                    ['name' => 'General'], ['is_active' => true]
                )->id;
            }
        });
    }

    public function division(): BelongsTo { return $this->belongsTo(Division::class); }

    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }
}
