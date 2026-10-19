<?php

namespace App\Support;

final class Roles
{
    public const EXECUTIVE = 'executive';
    public const HR_ADMIN = 'hr_admin';
    public const TEAM_LEAD = 'team_lead';
    public const EMPLOYEE = 'employee';

    public static function all(): array
    {
        return [self::EXECUTIVE, self::HR_ADMIN, self::TEAM_LEAD, self::EMPLOYEE];
    }

    public static function label(string $role): string
    {
        return match ($role) {
            self::EXECUTIVE => 'Executive',
            self::HR_ADMIN => 'HR / Admin',
            self::TEAM_LEAD => 'Team Lead',
            self::EMPLOYEE => 'Employee',
            default => 'Unknown role',
        };
    }
}
