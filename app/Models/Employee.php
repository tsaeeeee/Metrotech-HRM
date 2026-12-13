<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Employee extends Model
{
    public const CONTACT_FIELDS = ['ktp_number', 'phone_number', 'emergency_contact', 'emergency_phone'];

    protected $hidden = [...self::CONTACT_FIELDS, 'region', 'joining_year', 'activation_deferred'];

    protected $fillable = [
        'employee_number', 'full_name', 'work_email', 'position_id', 'is_active', 'employment_started_on',
        'joining_year', 'region', ...self::CONTACT_FIELDS,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'employment_started_on' => 'immutable_date',
            'joining_year' => 'integer',
            'activation_deferred' => 'boolean',
            ...array_fill_keys(self::CONTACT_FIELDS, 'encrypted'),
        ];
    }

    // A known year bounds the leave period, not the employee's actual hire date.
    public function annualLeaveStart(): ?string
    {
        return $this->employment_started_on?->toDateString()
            ?? ($this->joining_year ? $this->joining_year.'-01-01' : null);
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
