<?php

namespace App\Domain\Maintenance;

use App\Domain\Payroll\PayrollManager;
use App\Domain\Scheduling\ShiftClock;
use App\Domain\Workflows\{AllowanceManager, LeaveManager, TimesheetManager, WeekSummary};
use App\Models\{AttendancePunch, AttendanceSession, Department, Employee, Position, RosterDayMark,
    ShiftAssignment, ShiftTemplate, Team, User, WeeklyTimesheet, Worksite};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Auth, DB, Schema};
use RuntimeException;

final class OctoberDemoData
{
    public const ACCOUNTS = [
        ['name'=>'DEMO Executive', 'email'=>'executive@hrm-demo.invalid', 'role'=>'executive'],
        ['name'=>'DEMO Team Lead', 'email'=>'lead@hrm-demo.invalid', 'role'=>'team_lead'],
        ['name'=>'Muhammad Tsabit Imanadi', 'email'=>'tsabit@metrotech.id', 'role'=>'employee', 'number'=>'20260025'],
        ['name'=>'DEMO Ardi Pratama', 'email'=>'ardi@hrm-demo.invalid', 'role'=>'employee', 'number'=>'DEMO-002'],
        ['name'=>'DEMO Maya Putri', 'email'=>'maya@hrm-demo.invalid', 'role'=>'employee', 'number'=>'DEMO-003'],
        ['name'=>'DEMO Raka Wijaya', 'email'=>'raka@hrm-demo.invalid', 'role'=>'employee', 'number'=>'DEMO-004'],
    ];

    public function preflight(): void
    {
        foreach ([...ResetHrmData::TABLES, 'users', 'migrations'] as $table) {
            if (!Schema::hasTable($table)) throw new RuntimeException('Update HRM migrations first; missing table: '.$table);
        }
        if (!function_exists('imagecreatetruecolor')) throw new RuntimeException('GD is required for the labelled demo evidence.');
        $today = CarbonImmutable::today('Asia/Jakarta');
        if ($today->lessThan('2026-10-31') || $today->subDays(90)->greaterThan('2026-10-26')) {
            throw new RuntimeException('This October 2026 scenario must run from 31 October 2026 through 24 January 2027.');
        }
        if (User::where('role','hr_admin')->whereIn('email',array_column(self::ACCOUNTS,'email'))->exists()) {
            throw new RuntimeException('A preserved HR/Admin already uses a demo email. No accounts were changed.');
        }
    }

    public function seed(User $admin, #[\SensitiveParameter] string $password, string $photo, string $photoHash): array
    {
        $beforeMail = config('workflow_mail.enabled');
        $beforePayroll = config('payroll.email_enabled');
        $beforeUser = Auth::user();
        config(['workflow_mail.enabled'=>false, 'payroll.email_enabled'=>false]);
        Auth::setUser($admin);
        try {
            return DB::transaction(function () use ($admin, $password, $photo, $photoHash) {
                $users = [];
                foreach (self::ACCOUNTS as $account) {
                    $users[] = User::create(['name'=>$account['name'], 'email'=>$account['email'],
                        'role'=>$account['role'], 'password'=>$password, 'is_active'=>true]);
                }
                [$executive, $lead] = $users;
                $department = Department::create(['code'=>'DEMO-OPS','name'=>'DEMO Operations','is_active'=>true]);
                $position = Position::create(['department_id'=>$department->id,'name'=>'DEMO Infrastructure Engineer','is_active'=>true]);
                $site = Worksite::create(['code'=>'DEMO-JKT','name'=>'DEMO Jakarta Worksite',
                    'address'=>'Synthetic demo location — not an operational worksite',
                    'latitude'=>-6.2000000,'longitude'=>106.8166667,'geofence_radius_m'=>150,
                    'max_accuracy_m'=>50,'timezone'=>'Asia/Jakarta','is_active'=>true]);
                $teams = [
                    Team::create(['code'=>'DEMO-MS','name'=>'DEMO Managed Services','policy_type'=>'ms','is_active'=>true]),
                    Team::create(['code'=>'DEMO-MOB','name'=>'DEMO Mobile Operations','policy_type'=>'mobile','is_active'=>true]),
                ];
                $lead->leadTeams()->attach(array_map(fn($team)=>$team->id,$teams));
                $shift = ShiftTemplate::create(['code'=>'DEMO-DAY','name'=>'DEMO Day Shift','start_time'=>'08:00',
                    'end_time'=>'16:00','duration_minutes'=>480,'is_active'=>true]);
                $people = [];
                foreach (array_slice(self::ACCOUNTS,2) as $index=>$account) {
                    $user = $users[$index+2]; $team = $teams[$index < 2 ? 0 : 1];
                    $employee = Employee::create(['employee_number'=>$account['number'],'full_name'=>$account['name'],
                        'work_email'=>$account['email'],'position_id'=>$position->id,'is_active'=>true,'employment_started_on'=>'2024-01-01']);
                    $employee->user_id=$user->id; $employee->save();
                    $employee->memberships()->create(['team_id'=>$team->id,'started_at'=>'2024-01-01']);
                    app(AllowanceManager::class)->save($admin,['employee_id'=>$employee->id,'period_from'=>'2026-01-01',
                        'period_to'=>'2026-12-31','entitlement'=>12,'carryover'=>0,'opening_used'=>0,'version'=>0,
                        'legacy_reviewed'=>true,'reason'=>'DEMO annual allowance, not a production balance.']);
                    $people[] = compact('user','employee','team');
                    for ($date=CarbonImmutable::parse('2026-10-01','Asia/Jakarta'); $date->format('Y-m')==='2026-10'; $date=$date->addDay()) {
                        if ($date->isWeekend()) {
                            RosterDayMark::create(['employee_id'=>$employee->id,'work_date'=>$date->toDateString(),'mark'=>'off','updated_by'=>$admin->id]);
                            continue;
                        }
                        [$in,$out]=ShiftClock::window($date->toDateString(),'08:00','16:00','Asia/Jakarta');
                        $in=CarbonImmutable::parse($in,'UTC');
                        $out=CarbonImmutable::parse($out,'UTC');
                        $assignment=ShiftAssignment::create(['employee_id'=>$employee->id,'team_id'=>$team->id,'shift_template_id'=>$shift->id,
                            'worksite_id'=>$team->policy_type==='ms' ? $site->id : null,'work_date'=>$date->toDateString(),
                            'timezone'=>'Asia/Jakarta','policy_type'=>$team->policy_type,'starts_at_utc'=>$in,'ends_at_utc'=>$out,
                            'status'=>'scheduled','assigned_by'=>$admin->id]);
                        // Leave demos must have no attendance, otherwise real approval rules reject them.
                        $leaveDates = match($index) { 0=>['2026-10-26'], 1=>['2026-10-26','2026-10-27','2026-10-28'], 2=>['2026-10-28'], default=>[] };
                        if (in_array($date->toDateString(),$leaveDates,true)) continue;
                        $minutes = ($index===0 && $date->toDateString()==='2026-10-21') ? 360
                            : (($index===1 && $date->toDateString()==='2026-10-22') ? 420 : 480);
                        $session=AttendanceSession::create(['employee_id'=>$employee->id,'shift_assignment_id'=>$assignment->id,
                            'team_id'=>$team->id,'policy_type'=>$team->policy_type,'work_date'=>$date->toDateString(),'timezone'=>'Asia/Jakarta',
                            'status'=>$minutes===480 ? 'valid' : 'insufficient_hours','clock_in_at_utc'=>$in,
                            'clock_out_at_utc'=>$in->addMinutes($minutes),'elapsed_minutes'=>$minutes,
                            'created_at'=>$in,'updated_at'=>$in->addMinutes($minutes)]);
                        foreach (['in','out'] as $type) {
                            $at=$type==='in' ? $in : $in->addMinutes($minutes);
                            AttendancePunch::create(['attendance_session_id'=>$session->id,'punch_type'=>$type,'recorded_at_utc'=>$at,
                                'latitude'=>$site->latitude,'longitude'=>$site->longitude,'accuracy_m'=>10,
                                'worksite_id'=>$assignment->worksite_id,'distance_m'=>$assignment->worksite_id ? 0 : null,
                                'evidence_private_path'=>$photo,'evidence_sha256'=>$photoHash,'flags'=>[], 'created_at'=>$at,'updated_at'=>$at]);
                        }
                    }
                }

                // Advance through the real workflow services so hashes, snapshots and events agree.
                foreach ($people as $person) foreach (['2026-10-05','2026-10-12'] as $week) {
                    $this->weekAction($person['user'],$person,$week,'send_review');
                    $this->weekAction($lead,$person,$week,'submit');
                    $this->weekAction($executive,$person,$week,'approve');
                }
                foreach ($people as $i=>$person) {
                    $this->weekAction($person['user'],$person,'2026-10-19','send_review');
                    if ($i < 2) {
                        $date=$i===0 ? '2026-10-21' : '2026-10-22';
                        $sheet=$this->weekAction($lead,$person,'2026-10-19','return',[
                            'dates'=>[$date],'note'=>'DEMO: explain the early clock-out before weekly approval.']);
                        if ($i===1) app(TimesheetManager::class)->correct($person['user'],$sheet,[
                            'version'=>$sheet->version,'work_date'=>$date,'reason'=>'DEMO: approved family appointment; keep the actual seven recorded hours.']);
                    } elseif ($i===3) $this->weekAction($lead,$person,'2026-10-19','submit');
                }

                $leaveManager=app(LeaveManager::class);
                foreach ($people as $i=>$person) {
                    $from=match($i) { 0,1=>'2026-10-26',2=>'2026-10-28',default=>'2026-10-31' };
                    $leave=$leaveManager->request($person['user'],['employee_id'=>$person['employee']->id,
                        'type'=>match($i) { 0,2=>'annual',1=>'marriage',default=>'permission' },
                        'date_from'=>$from,'date_to'=>$i===1 ? '2026-10-28' : $from,
                        'event_date'=>$i===1 ? $from : null,'reason'=>'DEMO leave request for the October presentation.']);
                    if (in_array($i,[1,2],true)) $leaveManager->transition($lead,$leave,[
                        'version'=>$leave->version,'action'=>'review','basis_verified'=>true,'note'=>'DEMO: supporting basis reviewed.']);
                    if ($i===2) $leaveManager->transition($executive,$leave->refresh(),['version'=>$leave->version,'action'=>'approve','note'=>'DEMO approval.']);
                    if ($i===3) $leaveManager->transition($lead,$leave,['version'=>$leave->version,'action'=>'reject','note'=>'DEMO: coverage unavailable.']);
                }

                $payrolls=[]; $payrollManager=app(PayrollManager::class);
                foreach ($people as $i=>$person) {
                    $entry=$payrollManager->create($admin,['employee_id'=>$person['employee']->id,'period'=>'2026-10','lines'=>[
                        ['kind'=>'income','label'=>'DEMO - Basic Salary','amount'=>7500000+$i*250000],
                        ['kind'=>'income','label'=>'Transportation Allowance','amount'=>800000],
                        ['kind'=>'income','label'=>'Meal Allowance','amount'=>600000],
                        ['kind'=>'income','label'=>'Overtime Pay','amount'=>350000],
                        ['kind'=>'deduction','label'=>'Employee Benefit Contribution','amount'=>150000],
                        ['kind'=>'deduction','label'=>'Salary Advance Repayment','amount'=>100000],
                    ]]);
                    if ($i>=1) $payrollManager->transition($admin,$entry,['version'=>$entry->version,'action'=>'submit','note'=>'DEMO approval simulation.']);
                    if ($i>=2) $payrollManager->transition($executive,$entry->refresh(),['version'=>$entry->version,'action'=>'approve','note'=>'DEMO approval simulation.']);
                    if ($i===3) $payrollManager->transition($admin,$entry->refresh(),['version'=>$entry->version,'action'=>'paid',
                        'payment_date'=>'2026-10-30','payment_reference'=>'DEMO-NO-TRANSFER-OCT2026','note'=>'DEMO only. No actual bank transfer.']);
                    $entry->refresh();
                    $payrolls[]=['employee'=>$person['employee']->full_name,'reference'=>$entry->reference,'status'=>$entry->status,'net'=>$entry->payload['net']];
                }
                if (DB::table('jobs')->exists() || DB::table('workflow_mail')->exists()) throw new RuntimeException('Demo unexpectedly queued mail; reset rolled back.');
                if (DB::select('PRAGMA foreign_key_check')) throw new RuntimeException('Demo foreign-key validation failed.');
                return ['payrolls'=>$payrolls,'accounts'=>self::ACCOUNTS,'employees'=>Employee::count(),
                    'shifts'=>ShiftAssignment::count(),'sessions'=>AttendanceSession::count(),'punches'=>AttendancePunch::count()];
            });
        } finally {
            config(['workflow_mail.enabled'=>$beforeMail, 'payroll.email_enabled'=>$beforePayroll]);
            if ($beforeUser) Auth::setUser($beforeUser); else Auth::guard()->forgetUser();
        }
    }

    private function weekAction(User $actor, array $person, string $week, string $action, array $extra=[]): WeeklyTimesheet
    {
        $sheet=WeeklyTimesheet::where('employee_id',$person['employee']->id)->where('team_id',$person['team']->id)->whereDate('week_start',$week)->first();
        $summary=app(WeekSummary::class)->build($person['employee']->id,$person['team']->id,$week);
        return app(TimesheetManager::class)->transition($actor,$person['employee'],$person['team']->id,$week,[
            'action'=>$action,'version'=>$sheet?->version ?? 0,'correction_revision'=>$sheet?->corrections()->max('id') ?? 0,
            'source_hash'=>$summary['hash'],...$extra]);
    }
}
