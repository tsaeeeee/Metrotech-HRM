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

    public function test_hr_provisions_executive_without_team_or_personal_timesheet(): void
    {
        $hr = $this->hr();
        $employee = $this->employee();
        $other = $this->employee(2);
        $team = $this->team('EXEC');
        $other->memberships()->create(['team_id' => $team->id, 'started_at' => now()]);
        $this->actingAs($hr);
        $page = $this->get(route('access.edit', $employee))->assertOk()
            ->assertSeeText('Account role')->assertSee('value="executive"', false);
        $this->accessPreview('access-create', $page->getContent());
        $link = $this->provision($employee, ['role' => 'executive']);
        auth()->logout();
        $password = 'ExecutivePassword934!';
        $this->post($link, ['password' => $password, 'password_confirmation' => $password])
            ->assertRedirect(route('login'))->assertSessionHasNoErrors();
        $user = $employee->fresh()->user;
        $this->post(route('login.submit'), ['email' => $user->email, 'password' => $password])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->get(route('dashboard'))->assertRedirect(route('dashboard.executive'));
        foreach (['dashboard.executive', 'approvals.index', 'leave.index', 'payroll.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get('/timesheets')->assertNotFound();
        $this->assertFalse(\App\Domain\Workflows\WorkflowAccess::decide($user, $other->id));
        $this->assertFalse(\App\Domain\Workflows\WorkflowAccess::decide($user, $employee->id));
        $this->get(route('access.index'))->assertForbidden();
        $this->get(route('attendance.index'))->assertForbidden();
        $this->post(route('access.provision', $other), ['role' => 'executive'])->assertForbidden();
        $this->patch(route('access.update', $employee), ['role' => 'employee', 'is_active' => 1])->assertForbidden();
        $this->assertSame(0, $user->leadTeams()->count());
        $this->assertSame(0, $employee->memberships()->count());
        $this->assertDatabaseMissing('weekly_timesheets', ['employee_id' => $employee->id]);
        $this->assertDatabaseMissing('shift_assignments', ['employee_id' => $employee->id]);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'executive', 'is_active' => true]);
        $page = $this->actingAs($hr)->get(route('access.edit', $employee))->assertOk()
            ->assertSee('value="executive" selected', false);
        $this->accessPreview('access-executive', $page->getContent());
    }

    public function test_hr_can_change_pending_employee_and_active_lead_to_executive(): void
    {
        $hr = $this->hr();
        $employee = $this->employee();
        $team = $this->team('MANAGED');
        $this->actingAs($hr);
        $link = $this->provision($employee);
        $this->patch(route('access.update', $employee), ['role' => 'executive', 'is_active' => 0])
            ->assertRedirect()->assertSessionHasNoErrors();
        auth()->logout();
        $this->post($link, ['password' => 'ExecutivePassword934!', 'password_confirmation' => 'ExecutivePassword934!'])
            ->assertRedirect(route('login'))->assertSessionHasNoErrors();
        $user = $employee->fresh()->user;
        $this->assertSame('executive', $user->role);
        $this->actingAs($hr)->patch(route('access.update', $employee), [
            'role' => 'team_lead', 'is_active' => 1, 'teams' => [$team->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $user->leadTeams()->count());
        $this->patch(route('access.update', $employee), [
            'role' => 'executive', 'is_active' => 1, 'teams' => [$team->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame('executive', $user->fresh()->role);
        $this->assertSame(0, $user->leadTeams()->count());
        $this->patch(route('access.update', $employee), ['role' => 'hr_admin', 'is_active' => 1])
            ->assertSessionHasErrors('role');
        $this->assertSame('executive', $user->fresh()->role);
    }

    public function test_sign_in_brand_identifies_the_hrm_site(): void
    {
        $page = $this->get('/login')->assertOk()
            ->assertSeeText('Human Resource Management')
            ->assertDontSeeText('Metrotech internal access');
        $this->accessPreview('login', $page->getContent());
    }

    private function accessPreview(string $name, string $html): void
    {
        $dir = getenv('PAYROLL_PREVIEW_DIR');
        if (!$dir) return;
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        // Never export the one-time invitation from the activation flow into CI artifacts.
        $html = preg_replace('~<div class="invite-reveal".*?<h2 class="access-section-title">~s', '<h2 class="access-section-title">', $html);
        $html = preg_replace_callback('~<link rel="stylesheet" href="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?">~', fn ($m) => '<style>'.file_get_contents(public_path('assets/'.$m[1])).'</style>', $html);
        $html = preg_replace_callback('~<script defer src="[^"]*/assets/([^"?]+)(?:\?[^" ]*)?"></script>~', fn ($m) => '<script>'.file_get_contents(public_path('assets/'.$m[1])).'</script>', $html);
        $html = str_replace(asset('assets/metrotech-logo.png'), 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/metrotech-logo.png'))), $html);
        file_put_contents($dir.'/'.$name.'.html', $html);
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

    public function test_team_lead_only_sees_shifts_of_explicitly_managed_teams(): void
    {
        $teamA = $this->team('ALPHA');
        $teamB = $this->team('BRAVO');
        $lead = User::factory()->create(['role' => 'team_lead', 'is_active' => true]);
        $lead->leadTeams()->sync([$teamA->id]);
        $workerA = $this->employee(15);
        $workerB = $this->employee(16);

        $template = ShiftTemplate::query()->create([
            'code' => 'DAYSHIFT', 'name' => 'Morning Shift',
            'start_time' => '09:00', 'end_time' => '17:00',
            'duration_minutes' => 480, 'is_active' => true,
        ]);
        $date = CarbonImmutable::today('Asia/Jakarta')->startOfWeek();

        foreach ([[$workerA, $teamA], [$workerB, $teamB]] as [$worker, $team]) {
            ShiftAssignment::query()->create([
                'employee_id' => $worker->id,
                'team_id' => $team->id,
                'shift_template_id' => $template->id,
                'work_date' => $date->toDateString(),
                'timezone' => 'Asia/Jakarta',
                'policy_type' => 'mobile',
                'starts_at_utc' => $date->setTime(9, 0)->utc()->format('Y-m-d H:i:s'),
                'ends_at_utc' => $date->setTime(17, 0)->utc()->format('Y-m-d H:i:s'),
                'status' => 'scheduled',
            ]);
        }

        $this->actingAs($lead)
            ->get(route('team.schedule', ['week' => $date->toDateString()]))
            ->assertOk()
            ->assertSeeText('Worker 15')
            ->assertDontSeeText('Worker 16');

        $lead->leadTeams()->sync([$teamB->id]);

        $this->get(route('team.schedule', ['week' => $date->toDateString()]))
            ->assertOk()
            ->assertSeeText('Worker 16')
            ->assertDontSeeText('Worker 15');
    }

    public function test_employee_my_schedule_does_not_expose_other_workers_shifts(): void
    {
        $me = $this->employee(20);
        $other = $this->employee(21);
        $user = User::factory()->create([
            'name' => $me->full_name, 'email' => $me->work_email,
            'role' => 'employee', 'is_active' => true,
        ]);
        $me->user_id = $user->id;
        $me->save();
        $team = $this->team('PRIVATE');
        $template = ShiftTemplate::query()->create([
            'code' => 'DAY', 'name' => 'Day shift',
            'start_time' => '09:00', 'end_time' => '17:00',
            'duration_minutes' => 480,
        ]);
        $date = CarbonImmutable::today('Asia/Jakarta')->startOfWeek();

        foreach ([$me, $other] as $employee) {
            ShiftAssignment::query()->create([
                'employee_id' => $employee->id,
                'team_id' => $team->id,
                'shift_template_id' => $template->id,
                'work_date' => $date->toDateString(),
                'timezone' => 'Asia/Jakarta',
                'policy_type' => 'mobile',
                'starts_at_utc' => $date->setTime(9, 0)->utc()->format('Y-m-d H:i:s'),
                'ends_at_utc' => $date->setTime(17, 0)->utc()->format('Y-m-d H:i:s'),
                'status' => 'scheduled',
            ]);
        }

        // Filter is always employee_id from the session, not a query parameter.
        $this->actingAs($user)->get(route('my.schedule', [
            'week' => $date->toDateString(), 'employee' => $other->id,
        ]))->assertOk()->assertSeeText('Day shift');
        $this->get(route('team.schedule'))->assertForbidden();

        $this->get(route('my.profile', ['employee' => $other->id]))
            ->assertOk()->assertDontSeeText($other->full_name);
    }

    public function test_opening_valid_invitation_while_hr_signed_in_never_consumes_it(): void
    {
        $hr = $this->hr();
        $employee = $this->employee(80);
        $this->actingAs($hr);
        $link = $this->provision($employee);
        $invite = EmployeeAccessInvitation::query()->firstOrFail();

        $this->get($link)->assertOk()
            ->assertSeeText('Another account is signed in')
            ->assertSeeText('Sign out and set employee password');
        $this->assertNull($invite->fresh()->used_at);
        $this->assertFalse($employee->fresh()->user->is_active);

        $password = 'ActivationPassword123!';
        $this->post($link, [
            'password' => $password, 'password_confirmation' => $password,
        ])->assertRedirect($link);
        $this->assertNull($invite->fresh()->used_at);

        $token = basename(parse_url($link, PHP_URL_PATH));
        $this->post(route('access.activate.switch', ['token' => $token]))
            ->assertRedirect($link);
        $this->assertGuest();
        $this->get($link)->assertOk()->assertSeeText('Activate your HRM account');
        $this->post($link, [
            'password' => $password, 'password_confirmation' => $password,
        ])->assertRedirect(route('login'));
        $this->assertNotNull($invite->fresh()->used_at);
        $this->assertTrue($employee->fresh()->user->is_active);
    }

}
