<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    protected $fillable = ['code', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function divisions(): HasMany { return $this->hasMany(Division::class); }

    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }
}
