<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Console\Command;

class CreateAdmin extends Command
{
    protected $signature = 'hrm:admin';

    protected $description = 'Create the initial Metrotech HR administrator';

    public function handle(): int
    {
        $name = trim((string) $this->ask('Display name', 'Metrotech HR Admin'));
        $email = strtolower(trim((string) $this->ask('Admin email')));

        if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Name and a valid email are required.');
            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error('An account already exists for that email. Nothing changed.');
            return self::FAILURE;
        }

        $password = (string) $this->secret('Password (minimum 12 characters)');
        $confirmation = (string) $this->secret('Confirm password');

        if (strlen($password) < 12 || !hash_equals($password, $confirmation)) {
            $this->error('Password too short or confirmation does not match.');
            return self::FAILURE;
        }

        User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => Roles::HR_ADMIN,
            'is_active' => true,
        ]);

        $this->info('HR admin created. No default account or password was used.');

        return self::SUCCESS;
    }
}
