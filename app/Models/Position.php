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
            // Legacy importers create positions by department. Keep them in General.
            if (!$position->division_id) {
                $position->division_id = Division::firstOrCreate(
                    ['department_id'=>$position->department_id,'name'=>'General'], ['is_active'=>true]
                )->id;
            }
            $position->department_id = Division::findOrFail($position->division_id)->department_id;
        });
    }

    public function division(): BelongsTo { return $this->belongsTo(Division::class); }
    public function employees(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(Employee::class); }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
