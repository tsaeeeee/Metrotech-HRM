<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_role_reaches_only_its_dashboard(): void
    {
        $roleRoutes = [
            'executive' => '/executive',
            'hr_admin' => '/hr',
            'team_lead' => '/team',
            'employee' => '/employee',
        ];

        foreach ($roleRoutes as $role => $allowedPath) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $this->actingAs($user);
            $this->get($allowedPath)->assertOk();
            $this->get('/dashboard')->assertRedirect($allowedPath);

            foreach ($roleRoutes as $otherPath) {
                if ($otherPath !== $allowedPath) {
                    $this->get($otherPath)->assertForbidden();
                }
            }

            auth()->logout();
        }
    }

    public function test_inactive_authenticated_user_is_forbidden_on_role_route(): void
    {
        $user = User::factory()->create(['role' => 'hr_admin', 'is_active' => false]);

        $this->actingAs($user)->get('/hr')->assertForbidden();
    }

    public function test_role_is_not_user_editable_through_any_registration_endpoint(): void
    {
        $this->post('/register', [
            'name' => 'Unexpected',
            'email' => 'new@example.com',
            'password' => 'password123456',
            'role' => 'executive',
        ])->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }
}
