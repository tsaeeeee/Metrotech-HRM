<?php

namespace Tests\Feature;

use App\Console\Commands\ImportEmployeeProfiles;
use App\Domain\Workflows\AnnualLeave;
use App\Models\{Department, Employee, Team};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Mail, Queue};
use Tests\Concerns\WorkflowFixtures;
use Tests\TestCase;

class EmployeeProfileTest extends TestCase
{
    use RefreshDatabase, WorkflowFixtures;

    private const MAPS = ['Test (A)=General|Lab|Tester|Unit', 'Director=General|Lab|Director|'];
    private const ROW = '| 1 | E-01 | Test One | Test<br>(A) | 0000000000000101 | 2020 | 08000000001 | Friend - 08000000002 | first@example.invalid | North |';
    private const ROW2 = '| 2 | E-02 | Test Two | Director | | 2024 | | | second@example.invalid | North |';

    private function prepareImport(): ImportEmployeeProfiles
    {
        Department::create(['name'=>'Lab', 'code'=>'LAB', 'is_active'=>true]);
        Team::create(['name'=>'Unit', 'code'=>'UNIT', 'policy_type'=>'mobile', 'is_active'=>true]);
        return app(ImportEmployeeProfiles::class);
    }

    public function test_preview_replay_and_edit_import_never_create_accounts_or_queue_mail(): void
    {
        Queue::fake();
        Mail::fake();
        $hr = $this->role('hr_admin');
        $cmd = $this->prepareImport();
        $rows = self::ROW."\n".self::ROW2;
        $this->assertSame(2, $cmd->import($rows, self::MAPS, true, 2, false)['new']);
        $this->assertDatabaseCount('positions', 0);
        $this->assertDatabaseCount('employees', 0);
        $cmd->import($rows, self::MAPS, true, 2, true);
        $this->assertSame(2, $cmd->import($rows, self::MAPS, true, 2, true)['existing']);
        $this->assertDatabaseCount('employees', 2);
        $this->assertDatabaseCount('team_memberships', 1);
        $e = Employee::where('employee_number', 'E-01')->sole();
        $this->assertSame('Unit', $e->currentMembership->team->name);
        $this->assertSame('08000000002', $e->emergency_phone);
        $this->assertNull($e->employment_started_on);
        $this->assertNull($e->user_id);

        $this->actingAs($hr)->patch(route('employees.update', $e), [
            'employee_number'=>$e->employee_number,'full_name'=>$e->full_name,
            'work_email'=>$e->work_email,'is_active'=>1,'position_id'=>$e->position_id,
            'region'=>'West','team_id'=>$e->currentMembership->team_id,'ktp_number'=>'',
        ])->assertSessionHasNoErrors();
        $this->assertSame('West', $e->refresh()->region);
        $this->assertSame('0000000000000101', $e->ktp_number);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('employee_access_invitations', 0);
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
        $this->post(route('access.provision', $e), ['role'=>'employee'])->assertSessionHasNoErrors();
        Queue::assertPushed(\App\Jobs\SendActivationEmail::class, 1);
        $this->assertFalse($e->refresh()->activation_deferred);
    }

    public function test_tab_separated_multiline_job_and_conflict_roll_back_all_rows(): void
    {
        $cmd = $this->prepareImport();
        $tsv = "1\tE-01\tTest One\t\"Test\n(A)\"\t\t2020\t08000000001\t\tfirst@example.invalid\tNorth";
        try {
            $cmd->import($tsv."\n".str_replace('E-01','E-02',$tsv), self::MAPS, true, 2, true);
            $this->fail('Duplicate email accepted');
        } catch (\DomainException $e) {
            $this->assertSame('Row 2: duplicate work_email', $e->getMessage());
        }
        $this->assertDatabaseCount('employees', 0);
        $this->assertDatabaseCount('positions', 0);
        $this->assertDatabaseCount('team_memberships', 0);
        $this->assertDatabaseCount('master_audit_logs', 0);
    }

    public function test_only_hr_can_edit_private_fields_and_identity_is_masked_and_not_audited(): void
    {
        $s = $this->person();
        $e = $s['employee'];
        $data = ['employee_number'=>$e->employee_number, 'full_name'=>$e->full_name,
            'work_email'=>$e->work_email,'position_id'=>$e->position_id,'team_id'=>$s['team']->id,
            'is_active'=>1,'phone_number'=>'+62000000001','emergency_phone'=>'08000000002',
            'emergency_contact'=>'Test contact','ktp_number'=>'0000000000000101','region'=>'North','joining_year'=>'2020'];
        $hr = $this->role('hr_admin');
        $this->actingAs($hr)->patch(route('employees.update', $e), $data)->assertSessionHasNoErrors();
        $e->refresh();
        $this->assertSame('0000000000000101', $e->ktp_number);
        $raw = DB::table('employees')->find($e->id);
        $details = DB::table('master_audit_logs')->where('entity','employees')->sole()->details;
        foreach (Employee::CONTACT_FIELDS as $field) {
            $this->assertNotSame($data[$field], $raw->$field);
            $this->assertArrayNotHasKey($field, $e->toArray());
            $this->assertStringNotContainsString($field, $details);
        }
        $this->get(route('employees.edit',$e))->assertOk()->assertSee('0101')->assertDontSee($data['ktp_number'])
            ->assertSee('Test contact');
        $this->patch(route('employees.update',$e), [...$data, 'ktp_number'=>'12345','emergency_phone'=>'','joining_year'=>'3000'])
            ->assertSessionHasErrors(['ktp_number','emergency_phone','joining_year']);
        $this->assertArrayNotHasKey('ktp_number', session()->getOldInput());
        $this->actingAs($this->role('executive'))->get(route('employees.edit',$e))->assertForbidden();
        $this->get(route('employees.index'))->assertOk()->assertDontSee('Test contact')->assertDontSee($data['phone_number']);
    }

    public function test_year_only_has_calendar_baseline_and_annual_request_survives_year_rollover(): void
    {
        $this->travelTo(now('Asia/Jakarta')->setDate(2026,1,2));
        $s = $this->person();
        $e = $s['employee'];
        $e->update(['joining_year'=>2026]);
        $leave = app(AnnualLeave::class);
        $this->assertNull($leave->allowance($e, '2025-12-31'));
        $this->assertSame(12, $leave->allowance($e, '2026-01-01')->entitlement);
        $this->shift($s, '2026-11-16');
        $this->actingAs($s['user'])->post(route('leave.store'), $this->leavePayload($s, [
            'type'=>'annual', 'date_to'=>'2026-11-16',
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('leave_requests', ['employee_id'=>$e->id,'type'=>'annual','status'=>'pending']);
        $this->assertSame(11, $leave->usage($leave->allowance($e,'2026-12-31'))['available']);
        $this->assertSame(12, $leave->usage($leave->allowance($e,'2027-01-01'))['available']);
        $this->get(route('leave.index',['balance_date'=>'2026-12-31']))->assertOk()->assertSee('<strong>11</strong>',false);
        $this->travelTo(now('Asia/Jakarta')->setDate(2026,12,15));
        $this->actingAs($this->role('hr_admin'))->patch(route('employees.update',$e), [
            'employee_number'=>$e->employee_number,'full_name'=>$e->full_name,'work_email'=>$e->work_email,
            'position_id'=>$e->position_id,'team_id'=>$s['team']->id,'is_active'=>1,
            'employment_started_on'=>'2026-11-17',
        ])->assertSessionHasErrors('workflow');
        $this->assertNull($e->refresh()->employment_started_on);
    }
}
