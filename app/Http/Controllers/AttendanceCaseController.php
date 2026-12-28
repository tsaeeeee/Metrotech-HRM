<?php
namespace App\Http\Controllers;

use App\Domain\Attendance\MissingClockIn;
use App\Domain\Workflows\{WorkflowAccess,WorkflowGuard};
use App\Models\{AttendanceActivity,AttendanceCase,AttendanceSession,Employee,RosterDayMark,ShiftAssignment};
use App\Support\MasterAudit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Domain\Workflows\PrivateDocument;

class AttendanceCaseController extends Controller
{
    public function index(Request $request)
    {
        return view('attendance.cases', ['title'=>'Attendance requests', ...$this->viewData($request)]);
    }

    /** Shared scoped data for the Task Attendance Request tab and legacy direct links. */
    public function viewData(Request $request): array
    {
        $actor = $request->user(); $q = AttendanceCase::with(['employee','team','activities','shift','history.actor']);
        WorkflowAccess::scope($q,$actor);
        $people = Employee::where('is_active',true)->whereHas('currentMembership.team',fn ($t) => $t->where('is_active',true));
        if (!$actor->hasRole('hr_admin')) $people->where(function ($q) use ($actor) {
            $q->where('user_id',$actor->id);
            if ($actor->hasRole('team_lead')) $q->orWhereHas('currentMembership',fn ($m) => $m->whereIn('team_id',$actor->leadTeams()->select('teams.id')));
        });
        $focus = $request->validate(['case'=>['nullable','integer']])['case'] ?? null;
        if ($focus) $q->whereKey($focus);
        $checkoutId = $request->validate(['checkout'=>['nullable','integer']])['checkout'] ?? null;
        $checkout = $checkoutId ? AttendanceSession::with(['assignment.team','requests'])->whereKey($checkoutId)
            ->where('employee_id',$actor->employee?->id ?? 0)->where('status','open')->firstOrFail() : null;
        if ($checkout) {
            abort_unless(WorkflowAccess::selfService($actor,$checkout->employee_id),403);
            if ($pending = $checkout->pendingCheckout()) {
                $q->whereKey($pending->id);
                $checkout = null;
            }
        }
        $checkinId = $request->validate(['checkin'=>['nullable','integer','min:1']])['checkin'] ?? null;
        $checkin = null;
        if ($checkinId && !$checkoutId) {
            $shift = ShiftAssignment::with('team')->whereKey($checkinId)
                ->where('employee_id', $actor->employee?->id ?? 0)->where('status', ShiftAssignment::SCHEDULED)->firstOrFail();
            abort_unless(WorkflowAccess::selfService($actor, $shift->employee_id), 403);
            $existing = AttendanceCase::where('shift_assignment_id', $shift->id)
                ->where('kind', 'missing_in')->whereIn('status', ['pending','reviewed','approved'])->first();
            if ($existing) {
                $q->whereKey($existing->id);
            } elseif (now('UTC')->gt($shift->clockInDeadline()) && !AttendanceSession::where('shift_assignment_id', $shift->id)->exists()) {
                $checkin = $shift;
            }
        }
        return ['checkin'=>$checkin, 'checkout'=>$checkout, 'cases'=>$q->orderByDesc('id')->paginate(20)->withQueryString(),
            'people'=>$actor->hasRole('executive') ? collect() : $people->orderBy('full_name')->get()];
    }

    public function store(Request $request)
    {
        $d=$request->validate(['employee_id'=>['required','integer'],'work_date'=>['required','date_format:Y-m-d'],
            'checkout_session_id'=>['nullable','integer','min:1'],
            'checkin_shift_id'=>['nullable','integer','min:1'],
            'kind'=>['required',Rule::in(array_diff(array_keys(AttendanceCase::KINDS),['schedule','leave_cancel']))],'reason'=>['required','string','min:3','max:2000'],
            'claimed_in'=>['nullable','date_format:Y-m-d\TH:i'],'claimed_out'=>['nullable','date_format:Y-m-d\TH:i'],'unpaid_break_minutes'=>['nullable','integer','between:0,1440'],'emergency'=>['nullable','boolean'],'document'=>['nullable','file','mimes:pdf,jpeg,png','max:5120']]);
        $actor=$request->user();
        $path=null;
        try {
        DB::transaction(function () use ($d,$actor,&$path) {
            $e=Employee::lockForUpdate()->findOrFail($d['employee_id']); $team=$e->currentMembership()->first()?->team;
            abort_unless($e->is_active && $team?->is_active,403);
            $kind=$d['kind']; $date=$d['work_date'];
            if (!(WorkflowAccess::selfService($actor,$e->id) || ($actor->hasRole('hr_admin') || ($kind==='rest_work' && WorkflowAccess::review($actor,$e->id,$team->id)))))
                WorkflowGuard::reject('Employees submit their own attendance explanations or corrections. HR and Team Leaders may request rest-day work for their team.');
            WorkflowGuard::schedule($e->id,$date);
            if ($kind === 'missing_out') {
                // The original punch fixes the shift and approver scope, even after a transfer.
                [$session, $shift] = $this->openCheckout($e->id, $date, $d['checkout_session_id'] ?? null);
                $team = $shift->team;
            } elseif ($kind === 'missing_in') {
                $shift = MissingClockIn::resolve($e->id, $date, $d['checkin_shift_id'] ?? null);
                $team = $shift->team;
                $session = null;
            } else {
                $shift=ShiftAssignment::where('team_id',$team->id)->where('employee_id',$e->id)->whereDate('work_date',$date)->where('status','scheduled')->first();
                $session=$shift ? AttendanceSession::where('shift_assignment_id',$shift->id)->first() : null;
            }
            $now=CarbonImmutable::now('UTC'); $in=null; $out=null; $break=null; $snapshot=null;
            if ($kind==='late_in' && !config('company_policy.enabled')) WorkflowGuard::reject('Late unlock is not required under the current attendance policy.');
            $extra=in_array($kind,['rest_work','oncall'],true);
            $urgent=$extra && (bool)($d['emergency'] ?? false);
            if ($extra) {
                $mark=RosterDayMark::where('employee_id',$e->id)->whereDate('work_date',$date)->value('mark');
                if ($shift || ($kind==='oncall' ? $mark!=='oncall' : !in_array($mark,['off','oncall'],true)))
                    WorkflowGuard::reject('Select an OFF or ONCALL roster day; on-call activity requires an ONCALL assignment.');
                if (!$urgent && $date < $now->setTimezone('Asia/Jakarta')->toDateString())
                    WorkflowGuard::reject('Rest-day work requires advance approval. Identify an actual emergency in the reason.');
            } else {
                if (!$shift) WorkflowGuard::reject('No scheduled shift for this team on that date.');
                if ($kind==='late_in' && ($shift->policy_type!=='ms' || $session || $now->lte($shift->starts_at_utc->addMinutes(15)) || $now->gt($shift->clockInDeadline())))
                    WorkflowGuard::reject('A late unlock requires a current Shift assignment with no Clock In.');
                if ($kind==='hours' && (!$session || $session->status!=='insufficient_hours'))
                    WorkflowGuard::reject('Choose a completed attendance record marked insufficient hours. Explain the shortfall; recorded hours will stay unchanged.');
                if (in_array($kind, AttendanceCase::ORIGINAL_LEAD_ONLY, true)
                    && (!$team?->is_active || (!WorkflowAccess::originalLeadApprovers($team->id,$e->id,$actor->id)->exists()
                        && !($kind === 'missing_out' && WorkflowAccess::ownCheckout($actor,$e->id,$team->id,$actor->id))))) {
                    WorkflowGuard::reject('No eligible Team Leader for the original shift. Contact HR to verify the original team and its Team Leader.');
                }
                if ($kind === 'missing_in') {
                    if (empty($d['claimed_in']) || empty($d['claimed_out']) || !isset($d['unpaid_break_minutes'])) {
                        WorkflowGuard::reject('Enter both actual times and unpaid break minutes for the missed shift.');
                    }
                    $in = CarbonImmutable::parse($d['claimed_in'], $shift->timezone)->utc();
                    $out = CarbonImmutable::parse($d['claimed_out'], $shift->timezone)->utc();
                    $break = (int) $d['unpaid_break_minutes'];
                    MissingClockIn::validateInterval($shift, $in, $out, $break);
                    $snapshot = MissingClockIn::snapshot($shift);
                }
                if ($kind==='correction') {
                    if (!$session || !$session->clock_out_at_utc || empty($d['claimed_in']) || empty($d['claimed_out']) || !isset($d['unpaid_break_minutes']))
                        WorkflowGuard::reject('Choose a completed attendance record and enter both actual times plus unpaid break minutes. Use Missing Clock Out for an open session.');
                    $in=CarbonImmutable::parse($d['claimed_in'],$shift->timezone)->utc();
                    $out=CarbonImmutable::parse($d['claimed_out'],$shift->timezone)->utc();
                    $elapsed=intdiv($out->timestamp-$in->timestamp,60);
                    if ($out->gt($now) || $elapsed<1 || $elapsed>1440 || $in->lt($shift->starts_at_utc->subHours(4)) || $out->gt($shift->ends_at_utc->addHours(4)) || $d['unpaid_break_minutes']>$elapsed)
                        WorkflowGuard::reject('Check the actual times and break against the selected shift. Future times and intervals longer than 24 hours are not allowed.');
                    $break=$d['unpaid_break_minutes'];
                    $snapshot=$session->only(['id','status','clock_in_at_utc','clock_out_at_utc','effective_minutes','unpaid_break_minutes']);
                }
                if ($kind==='missing_out') {
                    if (!$session || $session->status!=='open' || empty($d['claimed_out']) || !isset($d['unpaid_break_minutes']))
                        WorkflowGuard::reject('An open session, actual checkout time and unpaid break minutes are required.');
                    $out=CarbonImmutable::parse($d['claimed_out'],$shift->timezone)->utc();
                    $elapsed=intdiv($out->timestamp-$session->clock_in_at_utc->timestamp,60);
                    if ($out->gt($now) || $elapsed<1 || $elapsed>1440 || $d['unpaid_break_minutes']>$elapsed)
                        WorkflowGuard::reject('Enter the actual checkout after Clock In, not in the future, within 24 hours, and a valid break.');
                    $snapshot = ['id' => $session->id, 'clock_in' => $session->clock_in_at_utc->timestamp];
                    $break=$d['unpaid_break_minutes'];
                }
            }
            if (AttendanceCase::where('employee_id',$e->id)->whereDate('work_date',$date)->where('kind',$kind)->whereIn('status',['pending','reviewed','approved'])->exists())
                WorkflowGuard::reject('An open or approved request of this type already exists for this date.');
            $path=PrivateDocument::store($d['document'] ?? null);
            $case=AttendanceCase::create(['employee_id'=>$e->id,'team_id'=>$team->id,'kind'=>$kind,'work_date'=>$date,'reason'=>$d['reason'],
                'shift_assignment_id'=>$shift?->id,'scheduled_start'=>$shift?->starts_at_utc,'claimed_in'=>$in,'attendance_snapshot'=>$snapshot,'claimed_out'=>$out,'unpaid_break_minutes'=>$break,
                'emergency'=>$urgent,'document_path'=>$path,'requested_by'=>$actor->id,'status'=>'pending']);
            MasterAudit::record($case,'requested');
        });
        } catch (\Throwable $ex) {
            if ($path) \Illuminate\Support\Facades\Storage::disk('local')->delete($path);
            throw $ex;
        }
        return to_route($actor->hasRole('employee') ? 'tasks.index' : 'approvals.index', ['tab'=>'attendance'])
            ->with('success','Attendance request submitted.');
    }

    /** Resolve an open punch only for the authorized employee and its original roster day. */
    private function openCheckout(int $employeeId, string $date, ?int $sessionId): array
    {
        $sessions = AttendanceSession::where('employee_id', $employeeId)
            ->whereDate('work_date', $date)->where('status', AttendanceSession::OPEN)
            ->whereNull('clock_out_at_utc')
            ->when($sessionId !== null, fn ($q) => $q->whereKey($sessionId))
            ->lockForUpdate()->limit(2)->get();
        if ($sessions->count() !== 1) {
            WorkflowGuard::reject('Choose the open session in My Attendance and select Request Clock Out.');
        }

        $session = $sessions->first();
        $shift = ShiftAssignment::whereKey($session->shift_assignment_id)
            ->where('employee_id', $employeeId)->where('team_id', $session->team_id)
            ->whereDate('work_date', $date)->where('status', ShiftAssignment::SCHEDULED)
            ->where('policy_type', $session->policy_type)->where('timezone', $session->timezone)
            ->lockForUpdate()->first();
        if (!$shift) {
            WorkflowGuard::reject('The original shift no longer matches this Clock In. Contact HR.');
        }
        return [$session, $shift];
    }

    public function decide(Request $request, AttendanceCase $case)
    {
        $d=$request->validate(['action'=>['required',Rule::in(['approve','reject'])],'note'=>['nullable','required_if:action,reject','string','max:1000']]);
        DB::transaction(function () use ($case,$request,$d) {
            $e=Employee::lockForUpdate()->findOrFail($case->employee_id);
            $c=AttendanceCase::lockForUpdate()->findOrFail($case->id); $actor=$request->user();
            abort_unless(in_array($c->status,['pending','reviewed'],true)
                && WorkflowAccess::decideAttendance($actor,$c),403);
            $before=$c->getAttributes();
            if ($d['action']!=='reject') {
                $assignmentValid = in_array($c->kind, AttendanceCase::ORIGINAL_LEAD_ONLY, true)
                    ? $e->currentMembership()->whereHas('team', fn ($t) => $t->where('is_active', true))->exists()
                    : (int)$e->currentMembership()->value('team_id') === (int)$c->team_id;
                if (!$e->is_active || !$assignmentValid) {
                    WorkflowGuard::reject('The employee assignment has changed.');
                }
                if ($c->kind!=='leave_cancel') WorkflowGuard::schedule($e->id,$c->work_date->toDateString());
                if ($c->shift_assignment_id && !ShiftAssignment::whereKey($c->shift_assignment_id)->where('team_id',$c->team_id)->where('status','scheduled')->where('starts_at_utc',$c->scheduled_start)->exists())
                    WorkflowGuard::reject('The underlying shift changed; reject this request.');
            }
            {
                if ($d['action']==='approve' && $c->kind==='leave_cancel') {
                    $leave=\App\Models\LeaveRequest::lockForUpdate()->findOrFail($c->leave_request_id);
                    if ($leave->status!=='approved') WorkflowGuard::reject('The leave has already changed.');
                    app(\App\Domain\Workflows\LeaveManager::class)->transition($actor,$leave,['action'=>'cancel','version'=>$leave->version,'note'=>$c->reason],$c);
                }
                if ($d['action']==='approve' && $c->kind==='late_in') {
                    $shift=ShiftAssignment::findOrFail($c->shift_assignment_id);
                    if (now('UTC')->gt($shift->clockInDeadline()) || AttendanceSession::where('shift_assignment_id',$shift->id)->exists())
                        WorkflowGuard::reject('The punch window is no longer available. Reject the unlock. If no attendance was recorded, use Missing Clock In after the window closes.');
                }
                if ($d['action']==='approve' && $c->kind==='schedule') {
                    app(\App\Domain\Scheduling\RosterDay::class)->apply($c->proposed_roster,$actor->id,app(\App\Domain\Scheduling\ScheduleManager::class),$c);
                }
                if ($d['action']==='approve' && $c->kind==='correction') {
                    $s=AttendanceSession::where('shift_assignment_id',$c->shift_assignment_id)->lockForUpdate()->firstOrFail();
                    $current=$s->only(['id','status','clock_in_at_utc','clock_out_at_utc','effective_minutes','unpaid_break_minutes']);
                    if (json_encode($current)!==json_encode($c->attendance_snapshot)) WorkflowGuard::reject('The attendance changed after this request. Reject it and request a new correction.');
                    $previous=$s->getAttributes();
                    $s->update(['status'=>'corrected','effective_minutes'=>intdiv($c->claimed_out->timestamp-$c->claimed_in->timestamp,60)-$c->unpaid_break_minutes,
                        'unpaid_break_minutes'=>$c->unpaid_break_minutes]);
                    MasterAudit::record($s,'time_corrected',$previous);
                }
                if ($d['action']==='approve' && $c->kind==='missing_in') {
                    MissingClockIn::approve($c);
                }
                if ($d['action']==='approve' && $c->kind==='missing_out') {
                    [$s, $original] = $this->openCheckout($e->id, $c->work_date->toDateString(), $c->attendance_snapshot['id'] ?? null);
                    if ((int)$original->id !== (int)$c->shift_assignment_id || (int)$original->team_id !== (int)$c->team_id
                        || !$original->starts_at_utc->equalTo($c->scheduled_start)
                        || (isset($c->attendance_snapshot['clock_in']) && $c->attendance_snapshot['clock_in'] !== $s->clock_in_at_utc->timestamp)) {
                        WorkflowGuard::reject('The original shift or Clock In changed. Reject this request and verify the attendance record.');
                    }
                    $previous=$s->getAttributes();
                    // No synthetic GPS, photo, or raw Clock Out. Keep the approved correction separately.
                    $effective=intdiv($c->claimed_out->timestamp-$s->clock_in_at_utc->timestamp,60)-$c->unpaid_break_minutes;
                    $s->update(['status'=>'corrected','effective_minutes'=>$effective,'unpaid_break_minutes'=>$c->unpaid_break_minutes]);
                    MasterAudit::record($s,'checkout_corrected',$previous);
                }
                $c->reviewed_by ??= $actor->id;
                $c->reviewed_at ??= now();
                $c->fill(['status'=>$d['action']==='approve'?'approved':'rejected','decided_by'=>$actor->id,'decided_at'=>now(),'decision_note'=>$d['note'] ?? null]);
            }
            $c->save(); MasterAudit::record($c,$c->status,$before);
        });
        return back()->with('success','Attendance request updated.');
    }

    public function verifyActivity(Request $request, AttendanceCase $case, AttendanceActivity $activity)
    {
        abort_unless((int)$activity->attendance_case_id===(int)$case->id &&
            WorkflowAccess::review($request->user(),$case->employee_id,$case->team_id),403);
        DB::transaction(function () use ($case,$activity,$request) {
            Employee::lockForUpdate()->findOrFail($case->employee_id);
            $log=AttendanceActivity::lockForUpdate()->findOrFail($activity->id);
            if ($log->verified_by) WorkflowGuard::reject('Activity is already verified.');
            $before=$log->getAttributes(); $log->update(['verified_by'=>$request->user()->id,'verified_at'=>now()]);
            MasterAudit::record($log,'verified',$before);
        });
        return back()->with('success','Work interval verified.');
    }

    public function document(Request $request, AttendanceCase $case)
    {
        $actor=$request->user();
        abort_unless(WorkflowAccess::view($actor,$case->employee_id,$case->team_id),403);
        return PrivateDocument::download($case->document_path);
    }

    public function activity(Request $request, AttendanceCase $case)
    {
        abort_unless(WorkflowAccess::selfService($request->user(),$case->employee_id),403);
        $d=$request->validate(['start'=>['required','date_format:Y-m-d\TH:i'],'end'=>['required','date_format:Y-m-d\TH:i'],'description'=>['required','string','min:3','max:1000']]);
        DB::transaction(function () use ($d,$case) {
            $e=Employee::lockForUpdate()->findOrFail($case->employee_id);
            $c=AttendanceCase::lockForUpdate()->findOrFail($case->id);
            abort_unless($e->is_active && (int)$e->currentMembership()->value('team_id')===(int)$c->team_id
                && in_array($c->kind,['rest_work','oncall'],true) && $c->status==='approved',403);
            $from=CarbonImmutable::parse($d['start'],'Asia/Jakarta'); $to=CarbonImmutable::parse($d['end'],'Asia/Jakarta');
            if ($from->toDateString()!==$c->work_date->toDateString() || $to->lte($from) || $to->isFuture() || $to->timestamp-$from->timestamp>86400)
                WorkflowGuard::reject('Use actual times on the assigned date, within 24 hours.');
            if (!$c->emergency && $from->utc()->lt(CarbonImmutable::parse($c->decided_at,'UTC')))
                WorkflowGuard::reject('Non-emergency work must start after final approval.');
            WorkflowGuard::schedule($e->id,$from->toDateString());
            WorkflowGuard::schedule($e->id,$to->toDateString());
            $mark=RosterDayMark::where('employee_id',$e->id)->whereDate('work_date',$c->work_date->toDateString())->value('mark');
            if ($c->kind==='oncall' ? $mark!=='oncall' : !in_array($mark,['off','oncall'],true)) WorkflowGuard::reject('The rest or standby assignment has changed.');
            if (ShiftAssignment::where('employee_id',$e->id)->where('status','scheduled')->where('starts_at_utc','<',$to->utc())
                ->where('ends_at_utc','>',$from->utc())->exists()) WorkflowGuard::reject('The interval overlaps a regular shift.');
            if (AttendanceActivity::whereIn('attendance_case_id',AttendanceCase::where('employee_id',$e->id)->select('id'))
                ->where('started_at','<',$to->utc())->where('ended_at','>',$from->utc())->exists()) WorkflowGuard::reject('An actual work interval overlaps this entry.');
            $log=$c->activities()->create(['started_at'=>$from->utc(),'ended_at'=>$to->utc(),'minutes'=>intdiv($to->timestamp-$from->timestamp,60),'description'=>$d['description']]);
            MasterAudit::record($log,'activity_recorded');
        });
        return back()->with('success','Actual work recorded.');
    }
}
