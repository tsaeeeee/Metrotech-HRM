<?php

namespace App\Models;

use App\Support\Roles;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function leadTeams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_lead_assignments')->withTimestamps();
    }

    public function activationInvitation(): HasOne
    {
        return $this->hasOne(EmployeeAccessInvitation::class);
    }

    public function hasRole(string $role): bool
    {
        return $this->is_active && $this->role === $role;
    }

    public function dashboardRoute(): string
    {
        return match ($this->role) {
            Roles::EXECUTIVE => 'dashboard.executive',
            Roles::HR_ADMIN => 'dashboard.hr',
            Roles::TEAM_LEAD => 'dashboard.team',
            default => 'dashboard.employee',
        };
    }
}
