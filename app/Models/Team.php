<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    public const POLICY_MS = 'ms';
    public const POLICY_MOBILE = 'mobile';

    protected $fillable = ['code', 'name', 'policy_type', 'is_active', 'group_leader_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TeamMembership::class);
    }

    public function activeMemberships(): HasMany
    {
        return $this->memberships()->whereNull('ended_at');
    }

    public function policyLabel(): string
    {
        return match ($this->policy_type) {
            self::POLICY_MS => 'MS Team · Assigned Worksite',
            self::POLICY_MOBILE => 'Mobile Team · Flexible Location',
            default => 'Unknown policy',
        };
    }
}
