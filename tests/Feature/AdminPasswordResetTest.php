<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Password};
use Tests\TestCase;

class AdminPasswordResetTest extends TestCase
{
    use RefreshDatabase;
    public function test_only_hr_can_issue_reset_and_admin_password_is_required(): void
    {
        $target=User::factory()->create();
        foreach (['employee','team_lead','executive'] as $role) {
            $this->actingAs(User::factory()->create(['role'=>$role,'is_active'=>true]))->post(route('access.passwords.issue',$target),['current_password'=>'password'])->assertForbidden();
        }
        $hr=User::factory()->create(['role'=>'hr_admin','is_active'=>true,'password'=>'AdminPassword123']);
        $this->actingAs($hr)->post(route('access.passwords.issue',$target),['current_password'=>'wrong'])->assertSessionHasErrors('current_password');
        $this->assertDatabaseCount('password_reset_tokens',0);
    }
    public function test_reset_is_one_time_revokes_sessions_and_does_not_enable_disabled_account(): void
    {
        $hr=User::factory()->create(['role'=>'hr_admin','is_active'=>true,'password'=>'AdminPassword123']);
        $target=User::factory()->create(['is_active'=>false,'password'=>'OldPassword123']);
        $this->actingAs($hr)->post(route('access.passwords.issue',$target),['current_password'=>'AdminPassword123'])->assertRedirect(route('access.passwords'));
        $url=session('password_reset_url'); $token=basename(parse_url($url,PHP_URL_PATH));
        $this->assertTrue(Hash::check('OldPassword123',$target->fresh()->password));
        $this->assertStringNotContainsString($token,DB::table('master_audit_logs')->get()->toJson());
        DB::table('sessions')->insert(['id'=>'old-session','user_id'=>$target->id,'payload'=>'','last_activity'=>time()]);
        auth()->logout();
        $data=['email'=>$target->email,'token'=>$token,'password'=>'NewPassword123','password_confirmation'=>'NewPassword123'];
        $this->post(route('password.update'),$data)->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('NewPassword123',$target->fresh()->password));
        $this->assertFalse($target->fresh()->is_active);
        $this->assertDatabaseMissing('sessions',['id'=>'old-session']);
        $this->post(route('password.update'),$data)->assertSessionHasErrors('email');
    }
    public function test_expired_token_is_denied_and_all_user_roles_are_listed(): void
    {
        $hr=User::factory()->create(['role'=>'hr_admin','is_active'=>true]);
        $token=Password::broker()->createToken($hr);
        DB::table('password_reset_tokens')->update(['created_at'=>now()->subHours(2)]);
        $this->get(route('password.reset',['token'=>$token,'email'=>$hr->email]))->assertNotFound();
        $this->actingAs($hr)->get(route('access.passwords'))->assertOk()->assertSee($hr->email);
    }
}
