<?php
namespace App\Domain\Workflows;

use App\Models\{Employee, LeaveBackup, LeaveRequest, RosterDayMark, ShiftAssignment, Team, User, WorkflowEvent};
use Illuminate\Support\Facades\DB;

final class LeaveCoverage
{
    // Team/date coverage, minimum one working or standby colleague. This is not
    // a per-hour staffing quota; HR still checks skills and site coverage.
    public function inspect(LeaveRequest $leave): array
    {
        $from=$leave->date_from->toDateString(); $to=$leave->date_to->toDateString();
        $people=Employee::where('is_active',true)->whereHas('currentMembership',fn ($q)=>$q->where('team_id',$leave->team_id))->get()->keyBy('id');
        $ids=$people->keys();
        $shifts=ShiftAssignment::where('team_id',$leave->team_id)->whereBetween('work_date',[$from,$to.' 23:59:59'])->where('status','scheduled')->get();
        $marks=RosterDayMark::whereIn('employee_id',$ids)->whereBetween('work_date',[$from,$to.' 23:59:59'])->get();
        $leaves=LeaveRequest::whereIn('employee_id',$ids)->whereIn('status',['pending','reviewed','approved'])
            ->whereDate('date_from','<=',$to)->whereDate('date_to','>=',$from)->get();
        $required=$shifts->where('employee_id',$leave->employee_id)->map(fn ($s)=>$s->work_date->toDateString())->all();
        // The final standby employee may cover shifts already cancelled by other approved leave.
        $expectedDates=$shifts->map(fn ($s)=>$s->work_date->toDateString())->all();
        $cancelledIds=$leaves->where('status','approved')->flatMap(fn ($l)=>array_column($l->schedule_backup ?? [],'id'))->unique();
        if ($cancelledIds->isNotEmpty()) {
            foreach (ShiftAssignment::whereIn('id',$cancelledIds)->get(['work_date']) as $shift) $expectedDates[]=$shift->work_date->toDateString();
        }
        foreach ($marks->where('employee_id',$leave->employee_id)->where('mark','oncall') as $mark) {
            if (in_array($mark->work_date->toDateString(),$expectedDates,true)) $required[]=$mark->work_date->toDateString();
        }
        $required=array_values(array_unique($required)); sort($required);
        $backups=LeaveBackup::with(['employee','assigner'])->where('leave_request_id',$leave->id)->get()->keyBy(fn ($b)=>$b->work_date->toDateString());
        $days=[];
        foreach ($required as $day) {
            $available=function (int $id) use ($day,$people,$leaves,$leave): bool {
                if ($id===$leave->employee_id || !$people->has($id)) return false;
                return !$leaves->contains(fn ($l)=>(int)$l->employee_id===$id && $l->date_from->toDateString()<=$day && $l->date_to->toDateString()>=$day);
            };
            $cover=$shifts->filter(fn ($s)=>$s->work_date->toDateString()===$day && $available($s->employee_id))->pluck('employee_id')
                ->merge($marks->filter(fn ($m)=>$m->mark==='oncall' && $m->work_date->toDateString()===$day && $available($m->employee_id))->pluck('employee_id'))->unique();
            $backup=$backups->get($day);
            $valid=$backup && $available($backup->employee_id) && $backup->roster_hash===$this->fingerprint($backup->employee_id,$day)
                && !$this->reservedElsewhere($backup->employee_id,$day,$leave->id);
            $days[]=['date'=>$day,'covered'=>$cover->isNotEmpty() || $valid,'natural'=>$cover->isNotEmpty(),
                'backup'=>$backup,'backup_valid'=>(bool)$valid];
        }
        return ['days'=>$days,'gaps'=>array_values(array_filter($days,fn ($d)=>!$d['covered'])),
            'candidates'=>$people->except($leave->employee_id)->values()];
    }

    public function assign(User $actor, LeaveRequest $candidate, array $data): void
    {
        abort_unless($actor->hasRole('hr_admin'),403);
        DB::transaction(function () use ($actor,$candidate,$data) {
            $this->lockTeam($candidate->team_id);
            $leave=LeaveRequest::lockForUpdate()->findOrFail($candidate->id);
            if (!in_array($leave->status,['pending','reviewed'],true) || (int)$data['version']!==(int)$leave->version) WorkflowGuard::reject('This leave changed. Reload before assigning backup.');
            $coverage=$this->inspect($leave);
            $day=$data['work_date'];
            if (!in_array($day,array_column($coverage['days'],'date'),true)) WorkflowGuard::reject('Choose a required roster day for this leave.');
            if ($day<now('Asia/Jakarta')->toDateString()) WorkflowGuard::reject('Standby cannot be assigned retroactively. Reconcile the actual roster with HR.');
            $employee=$coverage['candidates']->firstWhere('id',(int)$data['employee_id']);
            if (!$employee || $this->onLeave($employee->id,$day) || $this->reservedElsewhere($employee->id,$day,$leave->id)) WorkflowGuard::reject('Select an active teammate without leave or another backup reservation on this date.');
            if (ShiftAssignment::where('employee_id',$employee->id)->whereDate('work_date',$day)->where('status','scheduled')->exists()) WorkflowGuard::reject('This employee already has a shift. Use an available teammate for standby.');
            $backup=LeaveBackup::updateOrCreate(['leave_request_id'=>$leave->id,'work_date'=>$day],
                ['employee_id'=>$employee->id,'assigned_by'=>$actor->id,'roster_hash'=>$this->fingerprint($employee->id,$day)]);
            $leave->increment('version');
            WorkflowEvent::create(['leave_request_id'=>$leave->id,'actor_id'=>$actor->id,'action'=>'backup_assigned',
                'note'=>'Standby backup: '.$employee->full_name.' · '.$day,
                'payload'=>['backup_id'=>$backup->id,'employee_id'=>$employee->id,'work_date'=>$day],'created_at'=>now()]);
        });
    }

    public function ensureAndApply(LeaveRequest $leave, User $actor): void
    {
        $coverage=$this->inspect($leave);
        if ($coverage['gaps']) WorkflowGuard::reject('HR must assign an available standby backup before approval: '.implode(', ',array_column($coverage['gaps'],'date')).'.');
        foreach ($coverage['days'] as $day) {
            // HR nominates the backup; this leader decision confirms leave + standby together.
            if ($day['natural'] || !$day['backup_valid']) continue;
            $backup=$day['backup'];
            $mark=RosterDayMark::where('employee_id',$backup->employee_id)->whereDate('work_date',$day['date'])->first();
            $before=$mark?->getAttributes() ?? [];
            if ($mark) $mark->update(['mark'=>'oncall','updated_by'=>$backup->assigned_by]);
            else $mark=RosterDayMark::create(['employee_id'=>$backup->employee_id,'work_date'=>$day['date'],'mark'=>'oncall','updated_by'=>$backup->assigned_by]);
            \App\Support\MasterAudit::record($mark,$before ? 'updated' : 'created',$before);
            // The employee receives schedule notification even though a leader finalized it.
            app(\App\Domain\Notifications\WorkflowMail::class)->backupSchedule($backup->employee_id,$leave->id,$day['date']);
        }
    }
    public function lockTeam(int $id): void
    {
        // SQLite acquires its write lock before reading coverage; no concurrent
        // approvals can both consume the final available teammate.
        Team::whereKey($id)->update(['updated_at'=>DB::raw('updated_at')]);
    }
    private function onLeave(int $id,string $day): bool
    {
        return LeaveRequest::where('employee_id',$id)->whereIn('status',['pending','reviewed','approved'])->whereDate('date_from','<=',$day)->whereDate('date_to','>=',$day)->exists();
    }
    private function reservedElsewhere(int $id,string $day,int $leaveId): bool
    {
        return LeaveBackup::where('employee_id',$id)->whereDate('work_date',$day)->where('leave_request_id','!=',$leaveId)
            ->whereIn('leave_request_id',LeaveRequest::whereIn('status',['pending','reviewed'])->select('id'))->exists();
    }
    private function fingerprint(int $id,string $day): string
    {
        $shifts=ShiftAssignment::where('employee_id',$id)->whereDate('work_date',$day)->orderBy('id')->get(['id','status','team_id','starts_at_utc','ends_at_utc'])->toArray();
        $marks=RosterDayMark::where('employee_id',$id)->whereDate('work_date',$day)->orderBy('id')->get(['id','mark'])->toArray();
        return hash('sha256',json_encode([$shifts,$marks],JSON_THROW_ON_ERROR));
    }
}
