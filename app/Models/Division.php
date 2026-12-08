<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class Division extends Model
{
    protected $fillable = ['name','is_active'];
    protected function casts(): array { return ['is_active'=>'boolean']; }
    public function departments(): HasMany { return $this->hasMany(Department::class); }
    public function positions(): HasMany { return $this->hasMany(Position::class); }
}
