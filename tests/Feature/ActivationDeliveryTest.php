<?php
namespace Tests\Feature;

use App\Domain\Access\ActivationInvitations;
use App\Jobs\SendActivationEmail;
use App\Mail\AccountActivation;
use App\Models\{Employee,EmployeeAccessInvitation};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Mail,Queue};
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class ActivationDeliveryTest extends TestCase {
    use RefreshDatabase, WorkflowFixtures;
    public function test_add_employee_creates_inactive_login_and_encrypted_queue_without_sending_in_http(): void {
        $s=$this->person(); Queue::fake(); Mail::fake();
        $this->actingAs($this->role('hr_admin'))->post(route('employees.store'),['employee_number'=>'AUTO01','full_name'=>'Activation Test','work_email'=>'activation@example.invalid',
            'position_id'=>$s['employee']->position_id,'team_id'=>$s['team']->id,'is_active'=>1])->assertSessionHasNoErrors();
        $employee=Employee::where('employee_number','AUTO01')->firstOrFail();
        $this->assertNotNull($employee->user_id); $this->assertFalse($employee->user->is_active);
        $this->assertDatabaseHas('employee_access_invitations',['user_id'=>$employee->user_id,'delivery_status'=>'queued']);
        Queue::assertPushed(SendActivationEmail::class,function ($job) use ($employee) {
            $this->assertSame(hash('sha256',$job->token),$employee->user->activationInvitation->token_hash);
            $this->assertInstanceOf(\Illuminate\Contracts\Queue\ShouldBeEncrypted::class,$job);
            return $job->email==='activation@example.invalid';
        });
        Mail::assertNothingSent();
    }
    public function test_delivery_is_once_and_link_activates_account_only_once(): void {
        $s=$this->person(); $user=$s['user']; $user->update(['is_active'=>false]);
        Queue::fake(); Mail::fake(); config(['mail.default'=>'smtp']);
        $url=app(ActivationInvitations::class)->issue($user); $token=basename(parse_url($url,PHP_URL_PATH));
        $job=new SendActivationEmail($user->id,$token,$user->email); $job->handle(); $job->handle();
        Mail::assertSent(AccountActivation::class,1);
        $this->assertDatabaseHas('employee_access_invitations',['user_id'=>$user->id,'delivery_status'=>'sent']);
        $this->post($url,['password'=>'ActivationSecure123!','password_confirmation'=>'ActivationSecure123!'])->assertRedirect(route('login'));
        $this->assertTrue($user->fresh()->is_active);
        $this->get($url)->assertNotFound();
    }
    public function test_superseded_changed_address_expired_or_disabled_profile_is_never_sent(): void {
        Queue::fake(); Mail::fake(); config(['mail.default'=>'smtp']);
        foreach (['renewed','email','expired','disabled'] as $index=>$mode) {
            $s=$this->person($index+1); $user=$s['user']; $user->update(['is_active'=>false]);
            $url=app(ActivationInvitations::class)->issue($user); $token=basename(parse_url($url,PHP_URL_PATH)); $oldEmail=$user->email;
            if ($mode==='renewed') app(ActivationInvitations::class)->issue($user);
            if ($mode==='email') $user->update(['email'=>'different'.$index.'@example.invalid']);
            if ($mode==='expired') EmployeeAccessInvitation::where('user_id',$user->id)->update(['expires_at'=>now()->subMinute()]);
            if ($mode==='disabled') $s['employee']->update(['is_active'=>false]);
            (new SendActivationEmail($user->id,$token,$oldEmail))->handle();
        }
        Mail::assertNothingSent();
    }
    public function test_unconfigured_mailer_has_visible_status_and_no_silent_success(): void {
        $s=$this->person(); $user=$s['user']; $user->update(['is_active'=>false]); Queue::fake(); Mail::fake();
        $url=app(ActivationInvitations::class)->issue($user);
        (new SendActivationEmail($user->id,basename(parse_url($url,PHP_URL_PATH)),$user->email))->handle();
        $this->assertDatabaseHas('employee_access_invitations',['user_id'=>$user->id,'delivery_status'=>'configuration_required']);
        Mail::assertNothingSent();
    }
    public function test_failed_employee_transaction_leaves_no_account_invite_or_queued_job(): void {
        $s=$this->person();
        try { DB::transaction(function () use ($s) {
            $employee=Employee::create(['employee_number'=>'ROLLBACK','full_name'=>'Rollback Test','work_email'=>'rollback@example.invalid','position_id'=>$s['employee']->position_id,'is_active'=>true]);
            app(ActivationInvitations::class)->provision($employee);
            throw new \RuntimeException('rollback');
        }); } catch (\RuntimeException) {}
        $this->assertDatabaseMissing('users',['email'=>'rollback@example.invalid']);
        $this->assertDatabaseCount('employee_access_invitations',0); $this->assertDatabaseCount('jobs',0);
    }
    public function test_worker_failure_is_visible_and_does_not_send_a_duplicate(): void {
        Queue::fake(); Mail::fake(); config(['mail.default'=>'smtp']);
        $s=$this->person(); $s['user']->update(['is_active'=>false]);
        $url=app(ActivationInvitations::class)->issue($s['user']);
        $job=new SendActivationEmail($s['user']->id,basename(parse_url($url,PHP_URL_PATH)),$s['user']->email);
        EmployeeAccessInvitation::where('user_id',$s['user']->id)->update(['delivery_status'=>'sending']);
        $job->failed(new \RuntimeException('worker timeout'));
        $job->handle();
        $this->assertDatabaseHas('employee_access_invitations',['user_id'=>$s['user']->id,'delivery_status'=>'uncertain']);
        Mail::assertNothingSent();
    }
    public function test_changed_pending_email_reissues_activation_but_disabled_used_account_stays_disabled(): void {
        Queue::fake(); Mail::fake(); $s=$this->person(); $hr=$this->role('hr_admin');
        $s['user']->update(['is_active'=>false]);
        $old=app(ActivationInvitations::class)->issue($s['user']);
        $data=['employee_number'=>$s['employee']->employee_number,'full_name'=>$s['employee']->full_name,
            'work_email'=>'new-address@example.invalid','position_id'=>$s['employee']->position_id,'team_id'=>$s['team']->id,'is_active'=>1];
        $this->actingAs($hr)->patch(route('employees.update',$s['employee']),$data)->assertRedirect()->assertSessionHasNoErrors();
        $invite=EmployeeAccessInvitation::sole();
        $this->assertNotSame(hash('sha256',basename(parse_url($old,PHP_URL_PATH))),$invite->token_hash);
        Queue::assertPushed(SendActivationEmail::class,2);
        $invite->update(['used_at'=>now()]);
        $this->patch(route('employees.update',$s['employee']),[...$data,'work_email'=>'disabled-account@example.invalid'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse($s['user']->fresh()->is_active);
        $this->assertNotNull($invite->fresh()->used_at);
        Queue::assertPushed(SendActivationEmail::class,2);
    }

}
