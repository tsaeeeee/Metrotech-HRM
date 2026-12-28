<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftAssignment extends Model
{
    public const SCHEDULED = 'scheduled';
    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'employee_id', 'team_id', 'shift_template_id', 'worksite_id', 'work_date',
        'timezone', 'policy_type', 'starts_at_utc', 'ends_at_utc',
        'status', 'assigned_by', 'cancelled_by', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date:Y-m-d',
            'starts_at_utc' => 'immutable_datetime',
            'ends_at_utc' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function matchesActiveTeam(?Team $team): bool
    {
        return $team?->is_active && (int) $team->id === (int) $this->team_id
            && $team->policy_type === $this->policy_type;
    }

    public function requiresCheckoutRequest(?Team $team, \Carbon\CarbonImmutable $now): bool
    {
        return !$this->matchesActiveTeam($team) || $now->gt($this->clockOutDeadline());
    }

    public function clockInDeadline(): \Carbon\CarbonImmutable
    {
        return $this->ends_at_utc->addHours(2);
    }

    public function clockOutDeadline(): \Carbon\CarbonImmutable
    {
        return $this->ends_at_utc->addHours(8);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function shiftTemplate(): BelongsTo
    {
        return $this->belongsTo(ShiftTemplate::class)->withTrashed();
    }

    public function worksite(): BelongsTo
    {
        return $this->belongsTo(Worksite::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
