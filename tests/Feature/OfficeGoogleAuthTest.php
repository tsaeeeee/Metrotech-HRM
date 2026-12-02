<?php
namespace Tests\Feature;
use App\Models\{User, CalendarConnection};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http, Queue};
use Tests\TestCase;

class OfficeGoogleAuthTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp(); Queue::fake(); Http::preventStrayRequests();
        config(['calendar.google.client_id'=>'client','calendar.google.client_secret'=>'secret',
            'calendar.google.redirect_uri'=>'https://hrm.example.test/auth/google/callback','calendar.google.domains'=>['metrotech.id']]);
    }
    private function responses(string $email, bool $verified=true): void
    {
        Http::fake([
            'oauth2.googleapis.com/token'=>Http::response(['access_token'=>'access-secret','refresh_token'=>'refresh-secret','expires_in'=>3600]),
            'openidconnect.googleapis.com/v1/userinfo'=>Http::response(['sub'=>'subject-1','email'=>$email,'email_verified'=>$verified,'hd'=>'metrotech.id']),
        ]);
    }
    private function state(?int $id=null): array { return ['calendar.oauth'=>['state'=>'valid-state','verifier'=>'verifier','user_id'=>$id,'expires'=>time()+600]]; }
    public function test_existing_active_office_user_can_sign_in_and_connect(): void
    {
        $user=User::factory()->create(['email'=>'person@metrotech.id','is_active'=>true]); $this->responses($user->email);
        $this->withSession($this->state())->get('/auth/google/callback?state=valid-state&code=code')->assertRedirect(route('calendar.index'));
        $this->assertAuthenticatedAs($user); $this->assertDatabaseHas('calendar_connections',['user_id'=>$user->id]);
    }
    public function test_unknown_and_disabled_users_are_not_provisioned_by_google(): void
    {
        $this->responses('unknown@metrotech.id');
        $this->withSession($this->state())->get('/auth/google/callback?state=valid-state&code=code')->assertSessionHasErrors('google');
        $this->assertGuest(); $this->assertDatabaseCount('users',0);
        User::factory()->create(['email'=>'unknown@metrotech.id','is_active'=>false]);
        $this->withSession($this->state())->get('/auth/google/callback?state=valid-state&code=code')->assertSessionHasErrors('google');
        $this->assertGuest(); $this->assertDatabaseCount('calendar_connections',0);
    }
    public function test_invalid_or_replayed_state_never_exchanges_a_code(): void
    {
        $this->withSession($this->state())->get('/auth/google/callback?state=wrong&code=code')->assertSessionHasErrors('google');
        $this->get('/auth/google/callback?state=valid-state&code=code')->assertSessionHasErrors('google');
        Http::assertNothingSent();
    }
    public function test_connecting_someone_elses_account_and_unverified_email_are_denied(): void
    {
        $user=User::factory()->create(['email'=>'person@metrotech.id','is_active'=>true]);
        User::factory()->create(['email'=>'other@metrotech.id','is_active'=>true]); $this->responses('other@metrotech.id');
        $this->actingAs($user)->withSession($this->state($user->id))->get('/auth/google/callback?state=valid-state&code=code')->assertSessionHasErrors('google');
        $this->assertDatabaseCount('calendar_connections',0);
        $this->responses($user->email,false);
        $this->withSession($this->state($user->id))->get('/auth/google/callback?state=valid-state&code=code')->assertSessionHasErrors('google');
    }
}
