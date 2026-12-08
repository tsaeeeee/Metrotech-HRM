<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Position extends Model
{
    protected $fillable = ['department_id', 'division_id', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Position $position) {
            // Preserve legacy imports by department while storing the canonical
            // Division > Department > Position relationship consistently.
            if (!$position->department_id) {
                throw new \InvalidArgumentException('A position must be assigned to a department.');
            }
            $position->division_id = Department::findOrFail($position->department_id)->division_id;
        });
    }

    public function division(): BelongsTo { return $this->belongsTo(Division::class); }
    public function employees(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(Employee::class); }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
