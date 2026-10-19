<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAccessInvitation;
use App\Models\MasterAuditLog;
use App\Models\Position;
use App\Models\ShiftAssignment;
use App\Models\ShiftTemplate;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EmployeeAccessTest extends TestCase
{
    use RefreshDatabase;

    private function hr(): User
    {
        return User::factory()->create(['role' => 'hr_admin', 'is_active' => true]);
    }

    private function employee(int $suffix = 1): Employee
    {
        $department = Department::query()->firstOrCreate(
            ['code' => 'OPS'],
            ['name' => 'Operations', 'is_active' => true]
        );
        $position = Position::query()->firstOrCreate(
            ['department_id' => $department->id, 'name' => 'Engineer'],
            ['is_active' => true]
        );

        return Employee::query()->create([
            'employee_number' => 'MT'.str_pad((string) $suffix, 4, '0', STR_PAD_LEFT),
            'full_name' => 'Worker '.$suffix,
            'work_email' => 'worker'.$suffix.'@example.invalid',
            'position_id' => $position->id,
            'is_active' => true,
        ]);
    }

    private function team(string $code): Team
    {
        return Team::query()->create([
            'code' => $code, 'name' => 'Team '.$code,
            'policy_type' => 'mobile', 'is_active' => true,
        ]);
    }

    private function provision(Employee $employee, array $extra = []): string
    {
        $this->post(route('access.provision', $employee), [
            'role' => 'employee', ...$extra,
        ])->assertRedirect(route('access.edit', $employee));

        $link = session('activation_url');
        $this->assertIsString($link);
        $this->assertStringContainsString('/activate/', $link);
        return $link;
    }

    public function test_hr_provisions_employee_and_one_time_password_activation(): void
    {
        $hr = $this->hr();
        $employee = $this->employee();
        $this->actingAs($hr);

        $this->get(route('access.index'))->assertOk()->assertSeeText('User Access');
        $link = $this->provision($employee);

        $user = $employee->fresh()->user;
        $this->assertNotNull($user);
        $this->assertFalse($user->is_active);
        $this->assertSame($employee->work_email, $user->email);
        $secret = basename(parse_url($link, PHP_URL_PATH));
        $invite = EmployeeAccessInvitation::query()->firstOrFail();
        $this->assertNotSame($secret, $invite->token_hash);
        $this->assertSame(hash('sha256', $secret), $invite->token_hash);

        auth()->logout();
        $this->post(route('login.submit'), [
            'email' => $user->email, 'password' => 'UnusablePassword123!',
        ])->assertSessionHasErrors('email');

        auth()->logout();
        $this->get($link)->assertOk()->assertSeeText('Activate your HRM account');
        $password = 'NewSecurePassword934!';
        $this->post($link, ['password' => $password, 'password_confirmation' => $password])
            ->assertRedirect(route('login'));
        $user->refresh();
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertNotNull($invite->fresh()->used_at);

        $this->post($link, ['password' => 'EvenBetterPassword123!', 'password_confirmation' => 'EvenBetterPassword123!'])
            ->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check($password, $user->fresh()->password));

        $this->post(route('login.submit'), ['email' => $user->email, 'password' => $password])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->get(route('my.profile'))->assertOk()->assertSeeText($employee->full_name);
        $this->get(route('my.schedule'))->assertOk()->assertSeeText('No shifts scheduled for this week');
        $this->get(route('access.index'))->assertForbidden();

        $audit = MasterAuditLog::query()->where('entity', 'users')->get();
        $this->assertGreaterThanOrEqual(2, $audit->count());
        $this->assertStringNotContainsString($password, $audit->toJson());
        $this->assertStringNotContainsString($secret, $audit->toJson());
        $this->assertStringNotContainsString($user->password, $audit->toJson());
    }

    public function test_expired_invitation_and_reissued_token_are_handled(): void
    {
        $hr = $this->hr();
        $employee = $this->employee();
        $this->actingAs($hr);
        $oldUrl = $this->provision($employee);
        EmployeeAccessInvitation::query()->firstOrFail()->update(['expires_at' => now()->subMinute()]);
        auth()->logout();

        $this->get($oldUrl)->assertNotFound();
        $this->post($oldUrl, ['password' => 'TestingPassword888!', 'password_confirmation' => 'TestingPassword888!'])
            ->assertSessionHasErrors('password');
        $this->assertFalse($employee->fresh()->user->is_active);

        $this->actingAs($hr);
        $this->post(route('access.renew', $employee))->assertRedirect();
        $newUrl = session('activation_url');
        $this->assertNotEquals($oldUrl, $newUrl);
        auth()->logout();
        $this->get($oldUrl)->assertNotFound();
        $this->get($newUrl)->assertOk();

        $this->post($newUrl, ['password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->assertFalse($employee->fresh()->user->is_active);
    }

    public function test_hr_can_deactivate_and_restore_account_without_erasing_records(): void
    {
        $hr = $this->hr();
        $employee = $this->employee();
        $this->actingAs($hr);
        $link = $this->provision($employee);
        auth()->logout();
        $this->post($link, ['password' => 'SecurePassword992!', 'password_confirmation' => 'SecurePassword992!'])
            ->assertRedirect();
        $user = $employee->fresh()->user;

        $this->actingAs($hr)->patch(route('access.update', $employee), [
            'role' => 'employee', 'is_active' => '0',
        ])->assertRedirect();
        $this->assertFalse($user->fresh()->is_active);
        $this->actingAs($user)->get(route('my.profile'))->assertForbidden();

        $this->actingAs($hr)->patch(route('access.update', $employee), [
            'role' => 'employee', 'is_active' => '1',
        ])->assertRedirect();
        $this->assertTrue($user->fresh()->is_active);
        $this->assertSame($employee->id, $user->fresh()->employee->id);
    }

    public function test_role_cross_scope_access_and_team_lead_mapping(): void
    {
        $hr = $this->hr();
        $employee = $this->employee(1);
        $other = $this->employee(2);
        $teamA = $this->team('A');
        $teamB = $this->team('B');
        $employee->memberships()->create(['team_id' => $teamA->id, 'started_at' => now()]);
        $other->memberships()->create(['team_id' => $teamB->id, 'started_at' => now()]);

        $this->actingAs($hr);
        $this->provision($employee, ['role' => 'team_lead', 'teams' => [$teamA->id]]);
        $lead = $employee->fresh()->user;

        $this->assertEquals([$teamA->id], $lead->leadTeams->pluck('id')->all());
        $this->assertFalse($lead->is_active);

        $lead->update(['is_active' => true]); // Bypass invitation only for isolated authorization fixture
        $this->actingAs($lead);

        $this->get(route('team.schedule'))->assertOk()->assertDontSeeText($other->full_name);
        $this->get(route('access.edit', $other))->assertForbidden();
        $this->get(route('employees.index'))->assertForbidden();
        $this->get(route('my.profile'))->assertOk()->assertSeeText($employee->full_name);
        $this->get(route('my.profile', ['employee' => $other->id]))->assertOk()
            ->assertDontSeeText($other->full_name);

        $this->actingAs($hr)->patch(route('access.update', $employee), [
            'role' => 'employee', 'is_active' => '1', 'teams' => [$teamB->id],
        ])->assertSessionHasErrors('is_active'); // invitation has not been consumed
    }

    public function test_unauthorized_employee_cannot_provision_or_modify_roles(): void
    {
        $hr = $this->hr();
        $employee = $this->employee();
        $stranger = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $this->actingAs($stranger);
        $this->post(route('access.provision', $employee), [
            'role' => 'hr_admin',
        ])->assertForbidden();
        $this->patch(route('access.update', $employee), [
            'role' => 'executive', 'is_active' => '1',
        ])->assertForbidden();
        $this->assertNull($employee->fresh()->user_id);
        $this->actingAs($hr)->post(route('access.provision', $employee), [
            'role' => 'hr_admin',
        ])->assertSessionHasErrors('role');
    }

    public function test_deactivated_employee_profile_blocks_login_and_existing_session(): void
    {
        $hr = $this->hr();
        $employee = $this->employee();
        $this->actingAs($hr);
        $link = $this->provision($employee);
        auth()->logout();
        $this->post($link, [
            'password' => 'WorkerPassword123!', 'password_confirmation' => 'WorkerPassword123!',
        ])->assertRedirect();
        $user = $employee->fresh()->user;
        $employee->update(['is_active' => false]);

        $this->post(route('login.submit'), [
            'email' => $user->email, 'password' => 'WorkerPassword123!',
        ])->assertSessionHasErrors('email');
        $this->actingAs($user)->get(route('my.schedule'))->assertForbidden();
    }
}
