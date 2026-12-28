<?php

namespace App\Domain\Scheduling;

use App\Models\AttendanceCase;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\RosterDayMark;
use App\Models\ShiftAssignment;
use App\Models\ShiftTemplate;
use App\Models\Team;
use App\Support\MasterAudit;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class RosterDay
{
    public function apply(array $data, int $actorId, ScheduleManager $manager, ?AttendanceCase $approval = null): void
    {
        $employee = Employee::query()->lockForUpdate()->findOrFail($data['employee_id']);
        $team = $employee->currentMembership()->with('team')->first()?->team;
        if (!$employee->is_active || !$team || !$team->is_active
            || (int) $team->id !== (int) $data['team']) {
            throw ValidationException::withMessages(['employee_id' => 'Employee is no longer active in this team. Refresh roster.']);
        }
        $day = $data['work_date'];
        \App\Domain\Workflows\WorkflowGuard::schedule($employee->id, $day);
        if ($day < CarbonImmutable::today('Asia/Jakarta')->toDateString()) {
            throw ValidationException::withMessages(['work_date' => 'Past roster days cannot be edited.']);
        }

        $assignment = ShiftAssignment::query()->lockForUpdate()
            ->where('employee_id', $employee->id)->whereDate('work_date', $day)->first();
        if ($assignment && AttendanceSession::query()->where('shift_assignment_id', $assignment->id)->exists()) {
            throw ValidationException::withMessages(['work_date' => 'Attendance has already been recorded for this shift. It cannot be changed in the planner.']);
        }

        $mark = RosterDayMark::query()->lockForUpdate()
            ->where('employee_id', $employee->id)->whereDate('work_date', $day)->first();

        if (str_starts_with($data['code'], 'SHIFT_') && !ShiftTemplate::whereKey((int) substr($data['code'], 6))->where('is_active', true)->exists()) {
            \App\Domain\Workflows\WorkflowGuard::reject('Refresh Schedule and select an active shift.');
        }
        if (config('company_policy.enabled') && ($assignment || $mark || $approval)) {
            $old = ['assignment'=>$assignment?->only(['id','status','team_id','shift_template_id','worksite_id','starts_at_utc','ends_at_utc']),
                'mark'=>$mark?->only(['id','mark'])];
            $fingerprint=hash('sha256',json_encode($old,JSON_THROW_ON_ERROR));
            $proposed=['employee_id'=>$employee->id,'team'=>$team->id,'work_date'=>$day,'code'=>$data['code'],'worksite_id'=>$data['worksite_id'] ?? null];
            if ($approval) {
                if ($approval->kind!=='schedule' || !in_array($approval->status,['pending','reviewed'],true) || $approval->proposed_roster!==$proposed || $approval->roster_hash!==$fingerprint)
                    \App\Domain\Workflows\WorkflowGuard::reject('The roster changed after submission. Reject and submit the current change.');
            } else {
                if (AttendanceCase::where('employee_id',$employee->id)->whereDate('work_date',$day)->where('kind','schedule')->whereIn('status',['pending','reviewed'])->exists())
                    \App\Domain\Workflows\WorkflowGuard::reject('A roster change is already under review for this date.');
                $oldCode=$assignment?->status==='scheduled' ? 'SHIFT_'.$assignment->shift_template_id : strtoupper($mark?->mark ?? 'CLEAR');
                if ($oldCode===$data['code'] && (!str_starts_with($oldCode,'SHIFT_') ||
                    ($assignment->matchesActiveTeam($team) && (int)$assignment->worksite_id===(int)$proposed['worksite_id']))) return;
                $c=AttendanceCase::create(['employee_id'=>$employee->id,'team_id'=>$team->id,'work_date'=>$day,'kind'=>'schedule','status'=>'pending',
                    'reason'=>'Roster: '.$oldCode.($assignment && $assignment->team_id !== $team->id ? ' (team #'.$assignment->team_id.' to #'.$team->id.')' : '').' → '.$data['code'].($proposed['worksite_id'] ? ' (worksite #'.$proposed['worksite_id'].')' : ''),
                    'requested_by'=>$actorId,'proposed_roster'=>$proposed,'roster_hash'=>$fingerprint]);
                MasterAudit::record($c,'schedule_change_requested');
                return;
            }
        }
        if (in_array($data['code'], ['OFF', 'ONCALL', 'CLEAR'], true)) {
            if ($assignment && $assignment->status === ShiftAssignment::SCHEDULED) {
                $manager->cancel($assignment, $actorId);
            }
            if ($data['code'] === 'CLEAR') {
                if ($mark) {
                    MasterAudit::record($mark, 'deleted', $mark->getAttributes());
                    $mark->delete();
                }
                return;
            }
            if ($mark) {
                if ($mark->mark !== strtolower($data['code'])) {
                    $before = $mark->getAttributes();
                    $mark->update(['mark' => strtolower($data['code']), 'updated_by' => $actorId]);
                    MasterAudit::record($mark, 'updated', $before);
                }
            } else {
                $mark = RosterDayMark::query()->create([
                    'employee_id' => $employee->id, 'work_date' => $day,
                    'mark' => strtolower($data['code']), 'updated_by' => $actorId,
                ]);
                MasterAudit::record($mark, 'created');
            }
            return;
        }

        $id = (int) substr($data['code'], 6);
        $template = ShiftTemplate::query()->whereKey($id)->where('is_active', true)->first();
        if (!$template) {
            throw ValidationException::withMessages(['code' => 'Select an active shift code.']);
        }
        $siteId = $team->policy_type === Team::POLICY_MS ? ($data['worksite_id'] ?? null) : null;
        $manager->save([
            'employee_id' => $employee->id, 'work_date' => $day,
            'shift_template_id' => $template->id, 'worksite_id' => $siteId,
        ], $actorId, $assignment);

        if ($mark) {
            MasterAudit::record($mark, 'deleted', $mark->getAttributes());
            $mark->delete();
        }
    }

}
