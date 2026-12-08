<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class Division extends Model
{
    protected $fillable = ['department_id','name','is_active'];
    protected function casts(): array { return ['is_active'=>'boolean']; }
    public function department(): BelongsTo { return $this->belongsTo(Department::class); }
    public function positions(): HasMany { return $this->hasMany(Position::class); }
}
