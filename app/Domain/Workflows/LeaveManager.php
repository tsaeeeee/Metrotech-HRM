<?php
namespace App\Domain\Workflows;

use App\Models\AttendanceCase;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\ShiftAssignment;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Support\MasterAudit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class LeaveManager
{
    public function request(User $actor, array $data): LeaveRequest
    {
        return DB::transaction(function () use ($actor, $data) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($data['employee_id']);
            abort_unless($actor->hasRole('hr_admin') || WorkflowAccess::selfService($actor, $employee->id), 403);
            $team = $employee->currentMembership()->with('team')->first()?->team;
            if (!$employee->is_active || !$team?->is_active) WorkflowGuard::reject('An active employee and team are required.');
            $start = CarbonImmutable::parse($data['date_from'], 'Asia/Jakarta');
            $end = CarbonImmutable::parse($data['date_to'], 'Asia/Jakarta');
            if ($end->lessThan($start) || $start->diffInDays($end) > ($data['type'] === 'annual' ? 89 : 365) || $start->lessThan(CarbonImmutable::today('Asia/Jakarta')->subDays(90))) WorkflowGuard::reject('Choose up to 90 calendar days for annual leave or 366 for other leave, starting no more than 90 days ago.');
            if (LeaveRequest::query()->where('employee_id', $employee->id)->whereIn('status', ['pending','reviewed','approved'])
                ->whereDate('date_from', '<=', $data['date_to'])->whereDate('date_to', '>=', $data['date_from'])->exists()) WorkflowGuard::reject('An active leave request overlaps these dates.');
            foreach ($this->dates($data['date_from'], $data['date_to']) as $date) WorkflowGuard::period($employee->id, $date);
            LeavePolicy::validate($data);
            $annual = $data['type'] === 'annual' ? app(AnnualLeave::class)->check($employee,$data['date_from'],$data['date_to']) : null;
            $case = $data['type'] !== 'annual' ? app(CaseLeave::class)->check($employee,$data) : null;
            if ($case) app(CaseLeave::class)->remember($employee,$data,$case,$actor);
            $leave = LeaveRequest::query()->create([
                'employee_id'=>$employee->id, 'team_id'=>$team->id, 'type'=>$data['type'],
                'date_from'=>$data['date_from'], 'date_to'=>$data['date_to'], 'reason'=>$data['reason'], 'requested_by'=>$actor->id, 'status'=>'pending', 'version'=>1,
                'annual_work_dates'=>$annual['dates'] ?? null, 'event_date'=>$case['event_date'] ?? $data['event_date'] ?? null, 'entitlement_dates'=>$case['dates'] ?? null,
                'document_path'=>$data['document_path'] ?? null,
                'supporting_reference'=>$data['supporting_reference'] ?? null,
            ]);
            $this->event($leave, $actor, 'requested', $data['reason']);
            return $leave;
        });
    }

    public function transition(User $actor, LeaveRequest $candidate, array $data, ?AttendanceCase $cancellation = null): void
    {
        DB::transaction(function () use ($actor, $candidate, $data, $cancellation) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($candidate->employee_id);
            $leave = LeaveRequest::query()->lockForUpdate()->findOrFail($candidate->id);
            abort_unless(WorkflowAccess::view($actor, $leave->employee_id, $leave->team_id), 403);
            if ((int) $leave->version !== (int) $data['version']) WorkflowGuard::reject('This request changed. Refresh before continuing.');
            $action = $data['action'];
            $note = trim($data['note'] ?? '');
            $reviewer = WorkflowAccess::review($actor, $employee->id, $leave->team_id);
            $owner = WorkflowAccess::decide($actor, $employee->id, $leave->team_id, $leave->reviewed_by, $leave->requested_by);
            if ($action === 'review') {
                abort_unless($reviewer, 403);
                if ($leave->status !== 'pending') WorkflowGuard::reject('Only pending requests can be reviewed.');
                $this->teamUnchanged($employee, $leave);
                if (LeavePolicy::needsVerification($leave->type) && !($data['basis_verified'] ?? false)) WorkflowGuard::reject('Confirm the event, duration and supporting basis before sending this request for approval.');
                if ($leave->type === 'annual') {
                    $annual = app(AnnualLeave::class)->check($employee,$leave->date_from->toDateString(),$leave->date_to->toDateString(),$leave);
                    $leave->annual_work_dates = $annual['dates'];
                }
                if ($leave->type !== 'annual') $this->checkCase($employee,$leave,true,$actor);
                $leave->basis_verified = (bool) ($data['basis_verified'] ?? false);
                $leave->status = 'reviewed';
                $leave->reviewed_by = $actor->id;
            } elseif ($action === 'approve') {
                abort_unless($owner, 403);
                if ($leave->status !== 'reviewed') WorkflowGuard::reject('This request needs a first-stage review before final approval.');
                $this->teamUnchanged($employee, $leave);
                foreach ($this->dates($leave->date_from->toDateString(), $leave->date_to->toDateString()) as $date) WorkflowGuard::period($employee->id, $date);
                if (AttendanceSession::query()->where('employee_id', $employee->id)
                    ->whereDate('work_date', '>=', $leave->date_from->toDateString())->whereDate('work_date', '<=', $leave->date_to->toDateString())->exists()) WorkflowGuard::reject('Attendance already exists on these dates. Resolve the attendance exception instead of replacing it with leave.');
                $shifts = ShiftAssignment::query()->where('employee_id', $employee->id)->where('status', 'scheduled')
                    ->whereDate('work_date', '>=', $leave->date_from->toDateString())->whereDate('work_date', '<=', $leave->date_to->toDateString())->orderBy('id')->lockForUpdate()->get();
                if ($leave->type === 'annual') {
                    $annual = app(AnnualLeave::class)->check($employee,$leave->date_from->toDateString(),$leave->date_to->toDateString(),$leave);
                    $leave->annual_work_dates = $annual['dates'];
                }
                if (LeavePolicy::needsVerification($leave->type) && !$leave->basis_verified) WorkflowGuard::reject('The reviewer must verify the event and leave basis first.');
                if ($leave->type !== 'annual') $this->checkCase($employee,$leave,false,$actor);
                $backup = [];
                foreach ($shifts as $shift) {
                    if ((int) $shift->team_id !== (int) $leave->team_id) WorkflowGuard::reject('The roster contains another team. Ask HR to reconcile the team assignment first.');
                    $backup[] = ['id'=>$shift->id, 'status'=>$shift->status, 'cancelled_at'=>$shift->cancelled_at?->toIso8601String(), 'cancelled_by'=>$shift->cancelled_by];
                    $before = $shift->getAttributes();
                    $shift->update(['status'=>'cancelled', 'cancelled_at'=>now(), 'cancelled_by'=>$actor->id]);
                    MasterAudit::record($shift, 'leave_approved', $before);
                }
                $leave->schedule_backup = $backup;
                $leave->status = 'approved';
                $leave->decided_by = $actor->id;
            } elseif ($action === 'reject') {
                abort_unless(config('company_policy.enabled')
                    ? (($reviewer && $leave->status === 'pending') || ($owner && $leave->status === 'reviewed'))
                    : ($reviewer || $owner), 403);
                if (!in_array($leave->status, ['pending','reviewed'], true) || !$note) WorkflowGuard::reject('Reject an open request with a reason.');
                $leave->status = 'rejected';
                $leave->decided_by = $actor->id;
            } elseif ($action === 'cancel') {
                if ($leave->status === 'approved') {
                    if (config('company_policy.enabled')) {
                        abort_unless($cancellation && $cancellation->kind === 'leave_cancel' && $cancellation->status === 'reviewed'
                            && (int)$cancellation->leave_request_id === (int)$leave->id && (int)$cancellation->team_id === (int)$leave->team_id
                            && WorkflowAccess::decide($actor,$employee->id,$leave->team_id,$cancellation->reviewed_by,$cancellation->requested_by),403);
                    } else {
                        abort_unless(($actor->hasRole('hr_admin') && !WorkflowAccess::own($actor,$employee->id)) || $owner,403);
                    }
                    if (!$note || $leave->date_from->toDateString() <= CarbonImmutable::today('Asia/Jakarta')->toDateString()) WorkflowGuard::reject('Approved leave can only be cancelled before it starts, with a reason.');
                    $this->teamUnchanged($employee, $leave);
                    foreach ($this->dates($leave->date_from->toDateString(), $leave->date_to->toDateString()) as $date) WorkflowGuard::period($employee->id, $date);
                    foreach ($leave->schedule_backup ?? [] as $saved) {
                        $shift = ShiftAssignment::query()->lockForUpdate()->findOrFail($saved['id']);
                        if ($shift->status !== 'cancelled' || $shift->starts_at_utc->lessThanOrEqualTo(now())) WorkflowGuard::reject('A saved shift has changed or already started. The leave cannot be cancelled automatically.');
                        $overlap = ShiftAssignment::query()->where('employee_id', $employee->id)->where('status', 'scheduled')
                            ->where('starts_at_utc', '<', $shift->ends_at_utc)->where('ends_at_utc', '>', $shift->starts_at_utc)->exists();
                        if ($overlap) WorkflowGuard::reject('Restoring the original roster would overlap another shift.');
                        $before = $shift->getAttributes();
                        $shift->update(['status'=>$saved['status'], 'cancelled_at'=>$saved['cancelled_at'], 'cancelled_by'=>$saved['cancelled_by']]);
                        MasterAudit::record($shift, 'leave_cancelled', $before);
                    }
                } else {
                    abort_unless(WorkflowAccess::selfService($actor, $employee->id) || $actor->hasRole('hr_admin'), 403);
                    if (!in_array($leave->status, ['pending','reviewed'], true)) WorkflowGuard::reject('This request is already closed.');
                    if (!$note) WorkflowGuard::reject('Provide a cancellation reason.');
                }
                $leave->status = 'cancelled';
            } else abort(422);
            $leave->version++;
            $leave->save();
            $this->event($leave, $actor, $action, $note);
        });
    }
    private function checkCase(Employee $employee, LeaveRequest $leave, bool $confirm, User $actor): void
    {
        $case=app(CaseLeave::class)->check($employee,['type'=>$leave->type,'date_from'=>$leave->date_from->toDateString(),
            'date_to'=>$leave->date_to->toDateString(),'event_date'=>$leave->event_date?->toDateString() ?? $leave->date_from->toDateString(),
            'supporting_reference'=>$leave->supporting_reference],$leave,$confirm,$actor);
        $leave->entitlement_dates=$case['dates']; $leave->event_date=$case['event_date'];
    }
    private function teamUnchanged(Employee $employee, LeaveRequest $leave): void
    {
        $team = $employee->currentMembership()->with('team')->first()?->team;
        if (!$employee->is_active || !$team?->is_active || (int) $team->id !== (int) $leave->team_id) WorkflowGuard::reject('Employee or team assignment changed. HR must reconcile this request before approval or roster restoration.');
    }
    private function dates(string $from, string $to): array
    {
        $dates = [];
        for ($d = CarbonImmutable::parse($from); $d->toDateString() <= $to; $d = $d->addDay()) $dates[] = $d->toDateString();
        return $dates;
    }
    private function event(LeaveRequest $leave, User $actor, string $action, string $note): void
    {
        WorkflowEvent::query()->create(['leave_request_id'=>$leave->id, 'actor_id'=>$actor->id, 'action'=>$action,
            'note'=>$note, 'payload'=>['status'=>$leave->status, 'version'=>$leave->version, 'schedule_backup'=>$leave->schedule_backup, 'annual_work_dates'=>$leave->annual_work_dates, 'basis_verified'=>$leave->basis_verified, 'entitlement_dates'=>$leave->entitlement_dates, 'event_date'=>$leave->event_date?->toDateString()], 'created_at'=>now()]);
    }
}
