<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Employee extends Model
{
    protected $fillable = [
        'employee_number', 'full_name', 'work_email', 'position_id', 'is_active', 'employment_started_on',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'employment_started_on'=>'immutable_date'];
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TeamMembership::class);
    }

    public function currentMembership(): HasOne
    {
        return $this->hasOne(TeamMembership::class)->whereNull('ended_at');
    }
}
