<?php

namespace Tests\Feature;

use App\Domain\Maintenance\{OctoberDemoData, ResetHrmData};
use App\Domain\Workflows\{PendingTasks, WeekSummary};
use App\Models\{AttendancePunch, AttendanceSession, Employee, LeaveRequest, PayrollEntry, User, WeeklyTimesheet};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Mail, Schema};
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class OctoberDemoTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-31 12:00','Asia/Jakarta'));
        config(['workflow_mail.enabled'=>true,'payroll.email_enabled'=>true]);
        Mail::fake();
    }
    protected function tearDown(): void { $this->travelBack(); parent::tearDown(); }

    private function install(User $admin): array
    {
        $demo=app(OctoberDemoData::class); $demo->preflight();
        return DB::transaction(function () use ($admin,$demo) {
            app(ResetHrmData::class)->clear();
            return $demo->seed($admin,'Random-Demo-Test-Password-2026','attendance/demo-test.jpg',str_repeat('a',64));
        });
    }

    public function test_reset_preserves_every_admin_and_replaces_old_records_with_coherent_october_data(): void
    {
        $admin=$this->role('hr_admin'); $admin->update(['remember_token'=>'old-browser-token']);
        $otherAdmin=$this->role('hr_admin'); $otherAdmin->update(['is_active'=>false]);
        $passwords=User::where('role','hr_admin')->pluck('password','id')->all();
        $old=$this->person(); $this->attendance($this->shift($old,'2026-10-01'));
        DB::table('sessions')->insert(['id'=>'old-session','user_id'=>$admin->id,'payload'=>'old','last_activity'=>1]);
        DB::table('cache')->insert(['key'=>'old-cache','value'=>'old','expiration'=>1]);
        DB::table('jobs')->insert(['queue'=>'payroll','payload'=>'old-job','attempts'=>0,'available_at'=>1,'created_at'=>1]);
        $migrations=DB::table('migrations')->orderBy('id')->get()->toJson();
        $result=$this->install($admin);
        $this->assertSame($passwords,User::where('role','hr_admin')->pluck('password','id')->all());
        $this->assertNull($admin->fresh()->remember_token);
        $this->assertFalse($otherAdmin->fresh()->is_active);
        $this->assertSame($migrations,DB::table('migrations')->orderBy('id')->get()->toJson());
        $this->assertDatabaseMissing('users',['id'=>$old['user']->id]);
        $this->assertDatabaseMissing('employees',['id'=>$old['employee']->id]);
        $this->assertSame(8,User::count()); $this->assertSame(4,Employee::count());
        $this->assertSame(88,$result['shifts']); $this->assertSame(83,$result['sessions']); $this->assertSame(166,$result['punches']);
        foreach (['sessions','cache','jobs','failed_jobs','workflow_mail','employee_access_invitations'] as $table) $this->assertDatabaseCount($table,0);
        $this->assertSame(8,WeeklyTimesheet::where('status','approved')->count());
        $this->assertSame(2,WeeklyTimesheet::where('status','returned')->count());
        $this->assertSame(1,WeeklyTimesheet::where('status','submitted')->count());
        $this->assertSame(1,WeeklyTimesheet::where('status','pending')->count());
        foreach (['pending','reviewed','approved','rejected'] as $status) $this->assertSame(1,LeaveRequest::where('status',$status)->count());
        foreach (['draft','submitted','approved','paid'] as $status) $this->assertSame(1,PayrollEntry::where('status',$status)->count());
        $this->assertSame(2,AttendanceSession::where('status','insufficient_hours')->count());
        $this->assertFalse(AttendanceSession::whereDate('work_date','<','2026-10-01')->orWhereDate('work_date','>','2026-10-31')->exists());
        foreach (WeeklyTimesheet::all() as $sheet) {
            $this->assertSame($sheet->source_hash,app(WeekSummary::class)->build($sheet->employee_id,$sheet->team_id,$sheet->week_start->toDateString())['hash']);
        }
        $tsabit=User::where('email','tsabit@metrotech.id')->sole();
        $this->assertSame('Muhammad Tsabit Imanadi',$tsabit->name);
        $this->assertSame('20260025',$tsabit->employee->employee_number);
        $this->assertTrue(Hash::check('Random-Demo-Test-Password-2026',$tsabit->password));
        $this->assertSame(9000000,PayrollEntry::where('employee_id',$tsabit->employee->id)->sole()->payload['net']);
        $this->assertNull(User::where('role','executive')->sole()->employee);
        $this->assertNotEmpty(DB::table('payroll_events')->get());
        $this->assertSame([],DB::select('PRAGMA foreign_key_check'));
        $this->assertTrue(config('workflow_mail.enabled')); $this->assertTrue(config('payroll.email_enabled'));
        Mail::assertNothingSent();
    }

    public function test_demo_records_can_continue_through_real_ui_approval_flows(): void
    {
        $admin=$this->role('hr_admin'); $this->install($admin);
        $tsabit=User::where('email','tsabit@metrotech.id')->sole();
        $lead=User::where('role','team_lead')->sole(); $boss=User::where('role','executive')->sole();
        $entry=PayrollEntry::where('employee_id',$tsabit->employee->id)->sole();
        $this->actingAs($admin)->post(route('payroll.transition',$entry),['version'=>$entry->version,'action'=>'submit'])->assertSessionHasNoErrors();
        $this->actingAs($boss)->get(route('approvals.index',['kind'=>'payroll']))->assertOk()->assertSeeText('Muhammad Tsabit Imanadi');
        $this->post(route('payroll.transition',$entry),['version'=>$entry->fresh()->version,'action'=>'approve'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('payroll.transition',$entry),['version'=>$entry->fresh()->version,'action'=>'paid',
            'payment_date'=>'2026-10-31','payment_reference'=>'DEMO-UI-NO-TRANSFER','payment_confirmed'=>1])->assertSessionHasNoErrors();
        $this->actingAs($tsabit)->get(route('payroll.show',$entry))->assertOk()->assertSeeText('9.000.000');
        $sheet=WeeklyTimesheet::where('employee_id',$tsabit->employee->id)->where('status','returned')->sole();
        $this->post(route('timesheets.correct',$sheet),['version'=>$sheet->version,'work_date'=>'2026-10-21',
            'reason'=>'DEMO family appointment, keep the six actual working hours.'])->assertSessionHasNoErrors();
        $person=['employee'=>$tsabit->employee,'team'=>$sheet->team];
        $this->post($this->weekUrl($person),$this->reviewPayload($person,'send_review','2026-10-19'))->assertSessionHasNoErrors();
        $this->actingAs($lead)->post($this->weekUrl($person),$this->reviewPayload($person,'submit','2026-10-19',['note'=>'DEMO documented early departure.']))->assertSessionHasNoErrors();
        $this->actingAs($boss)->post($this->weekUrl($person),$this->reviewPayload($person,'approve','2026-10-19'))->assertSessionHasNoErrors();
        $this->assertSame('approved',$sheet->fresh()->status);
        $leave=LeaveRequest::where('employee_id',$tsabit->employee->id)->sole();
        $this->leaveAction($lead,$leave,'review')->assertSessionHasNoErrors();
        $this->leaveAction($boss,$leave->fresh(),'approve')->assertSessionHasNoErrors();
        $this->assertSame('approved',$leave->fresh()->status);
        foreach ([$admin,$boss,$lead,$tsabit] as $user) {
            $count=app(PendingTasks::class)->summary($user)['total'];
            $this->actingAs($user)->get(route($user->dashboardRoute()))->assertOk()->assertSee('data-pending-tasks="'.$count.'"',false);
        }
        Mail::assertNothingSent();
    }

    public function test_unknown_tables_and_missing_active_admin_stop_before_deleting_data(): void
    {
        $admin=$this->role('hr_admin'); $old=$this->person();
        Schema::create('unexpected_extension',fn($table)=>$table->id());
        try { app(ResetHrmData::class)->clear(); $this->fail('Unknown table must stop reset.'); }
        catch (\RuntimeException $error) { $this->assertStringContainsString('Unrecognized tables',$error->getMessage()); }
        $this->assertDatabaseHas('users',['id'=>$old['user']->id]);
        Schema::drop('unexpected_extension'); $admin->update(['is_active'=>false]);
        try { app(ResetHrmData::class)->clear(); $this->fail('Inactive admin must stop reset.'); }
        catch (\RuntimeException $error) { $this->assertStringContainsString('active HR/Admin',$error->getMessage()); }
        $this->assertDatabaseHas('employees',['id'=>$old['employee']->id]);
    }

    public function test_admin_email_collision_stops_before_reset(): void
    {
        $admin=$this->role('hr_admin'); $admin->update(['email'=>'tsabit@metrotech.id']);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('preserved HR/Admin');
        app(OctoberDemoData::class)->preflight();
    }
}
