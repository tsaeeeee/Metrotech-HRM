<?php
namespace App\Domain\Workflows;

use App\Models\Employee;
use App\Models\TimesheetCorrection;
use App\Models\User;
use App\Models\WeeklyTimesheet;
use App\Models\WorkflowEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class TimesheetManager
{
    public function transition(User $actor, Employee $employee, int $teamId, string $week, array $data): WeeklyTimesheet
    {
        return DB::transaction(function () use ($actor, $employee, $teamId, $week, $data) {
            Employee::query()->lockForUpdate()->findOrFail($employee->id);
            abort_unless(WorkflowAccess::timesheet($actor, $employee->id, $teamId), 403);
            $sheet = WeeklyTimesheet::query()->where('employee_id', $employee->id)->where('team_id', $teamId)
                ->whereDate('week_start', $week)->lockForUpdate()->first();
            if ((int) ($sheet?->version ?? 0) !== (int) $data['version']) WorkflowGuard::reject('This timesheet changed. Refresh before continuing.');
            if ((int) ($sheet?->corrections()->max('id') ?? 0) !== (int) $data['correction_revision']) WorkflowGuard::reject('A correction changed. Refresh and read the latest proposal.');
            $summary = app(WeekSummary::class)->build($employee->id, $teamId, $week);
            if (!hash_equals($summary['hash'], $data['source_hash'])) WorkflowGuard::reject('Attendance or schedule changed. Refresh and review the latest week.');
            if (!$summary['ready']) WorkflowGuard::reject('This week is still open, including overnight clock-out windows.');
            if (!collect($summary['rows'])->contains(fn ($r) => $r['shift_id'] || $r['leave_id'])) WorkflowGuard::reject('There is no shift or approved leave for this team and week.');
            $action = $data['action'];
            $note = trim($data['note'] ?? '');
            $reviewer = WorkflowAccess::review($actor, $employee->id, $teamId);
            $owner = WorkflowAccess::decide($actor, $employee->id, $teamId, $sheet?->reviewed_by);
            if ($action === 'send_review') {
                abort_unless(WorkflowAccess::selfService($actor,$employee->id),403);
                if ($sheet && !in_array($sheet->status,['returned','reopened'],true)) WorkflowGuard::reject('This week has already been submitted.');
                if ($sheet?->status === 'returned') {
                    foreach ($sheet->returned_dates ?? [] as $date) {
                        if (!$sheet->corrections()->whereDate('work_date',$date)->where('return_version',$sheet->correction_cycle ?? $sheet->version)->exists()) WorkflowGuard::reject('Add an explanation for every returned date before sending the week for review.');
                    }
                }
                $sheet=$this->save($sheet,$employee->id,$teamId,$week,[
                    'status'=>'submitted','snapshot'=>$sheet && hash_equals($sheet->source_hash,$summary['hash']) ? $sheet->snapshot : $summary['rows'],
                    'source_hash'=>$summary['hash'],'version'=>($sheet?->version ?? 0)+1,
                ]);
            } elseif ($action === 'request_change') {
                abort_unless(WorkflowAccess::selfService($actor,$employee->id),403);
                if ($sheet && !in_array($sheet->status,['returned','reopened'],true)) WorkflowGuard::reject('Return or reopen the submitted week before requesting another change.');
                if (empty($data['reason']) || mb_strlen(trim($data['reason'])) < 3) WorkflowGuard::reject('Explain why this attendance record needs changing.');
                $date=$data['work_date'] ?? '';
                if (!collect($summary['rows'])->contains(fn ($r) => $r['date']===$date && $r['shift_id'])) WorkflowGuard::reject('Choose a shift date in this week.');
                $version=($sheet?->version ?? 0)+1;
                $cycle=$sheet?->status==='returned' ? ($sheet->correction_cycle ?? $sheet->version) : $version;
                $dates=array_values(array_unique([...($sheet?->status==='returned' ? $sheet->returned_dates ?? [] : []),$date]));
                $sheet=$this->save($sheet,$employee->id,$teamId,$week,['status'=>'returned','returned_dates'=>$dates,
                    'correction_cycle'=>$cycle,'version'=>$version,'snapshot'=>$sheet && hash_equals($sheet->source_hash,$summary['hash']) ? $sheet->snapshot : $summary['rows'], 'source_hash'=>$summary['hash']]);
                $this->correct($actor,$sheet,[...$data,'version'=>$sheet->version]);
            } elseif ($action === 'reopen') {
                abort_unless($owner, 403);
                if ($sheet?->status !== 'approved' || !$note) WorkflowGuard::reject('Only an approved week can be reopened, with a reason.');
                $sheet->update(['status'=>'reopened', 'version'=>$sheet->version + 1, 'approved_by'=>null, 'approved_at'=>null]);
            } elseif ($action === 'return') {
                abort_unless(($reviewer && (!$sheet || in_array($sheet->status, ['submitted', 'returned', 'reopened'], true)))
                    || ($owner && $sheet?->status === 'pending'), 403);
                $dates = array_values(array_unique($data['dates'] ?? []));
                $allowed = collect($summary['rows'])->filter(fn ($r) => $r['shift_id'])->pluck('date')->all();
                if (!$note || !$dates || array_diff($dates, $allowed)) WorkflowGuard::reject('Select affected shift dates and provide a correction reason.');
                $values = ['status'=>'returned', 'returned_dates'=>$dates, 'version'=>($sheet?->version ?? 0) + 1, 'correction_cycle'=>($sheet?->version ?? 0)+1,
                    'snapshot'=>$sheet && hash_equals($sheet->source_hash, $summary['hash']) ? $sheet->snapshot : $summary['rows'], 'source_hash'=>$summary['hash']];
                $sheet = $this->save($sheet, $employee->id, $teamId, $week, $values);
            } elseif ($action === 'submit') {
                abort_unless($reviewer, 403);
                if ($sheet && !in_array($sheet->status, ['submitted', 'returned', 'reopened'], true)) WorkflowGuard::reject('This week is already submitted or approved.');
                $rows = $summary['rows'];
                // Retain previously reviewed corrections only when the underlying source is unchanged.
                if ($sheet && hash_equals($sheet->source_hash, $summary['hash'])) {
                    foreach ($rows as &$row) {
                        $previous = collect($sheet->snapshot)->firstWhere('date', $row['date']);
                        if (isset($previous['correction'])) $row['correction'] = $previous['correction'];
                    }
                    unset($row);
                }
                if ($sheet && $sheet->returned_dates) {
                    if (!$note) WorkflowGuard::reject('Add a review note when accepting corrections.');
                    foreach ($sheet->returned_dates ?? [] as $date) {
                        $correction = $sheet->corrections()->whereDate('work_date', $date)->where('return_version', $sheet->correction_cycle ?? $sheet->version)->latest('id')->first();
                        if (!$correction) WorkflowGuard::reject('Every returned date needs an explanation or correction before resubmission.');
                        foreach ($rows as &$row) {
                            if ($row['date'] === $date) $row['correction'] = [
                                'id'=>$correction->id, 'reason'=>$correction->reason, 'actor_id'=>$correction->actor_id,
                                'in'=>$correction->proposed_in_utc?->toIso8601String(), 'out'=>$correction->proposed_out_utc?->toIso8601String(),
                                'minutes'=>$correction->proposed_in_utc ? max(0,(int) (($correction->proposed_out_utc->timestamp - $correction->proposed_in_utc->timestamp) / 60) - ($row['unpaid_break_minutes'] ?? 0)) : $row['minutes'],
                                'reviewed_by'=>$actor->id,
                            ];
                        }
                        unset($row);
                    }
                }
                foreach ($rows as $row) if ($row['flags'] && !isset($row['correction'])) WorkflowGuard::reject('Return flagged dates for correction before submitting this week.');
                $sheet = $this->save($sheet, $employee->id, $teamId, $week, [
                    'status'=>'pending', 'snapshot'=>$rows, 'source_hash'=>$summary['hash'], 'returned_dates'=>[],
                    'version'=>($sheet?->version ?? 0) + 1, 'reviewed_by'=>$actor->id,
                ]);
            } elseif ($action === 'approve') {
                abort_unless($owner, 403);
                if ($sheet?->status !== 'pending' || !hash_equals($sheet->source_hash, $summary['hash'])) WorkflowGuard::reject('Only an unchanged reviewed week can be approved.');
                foreach ($sheet->snapshot as $row) if ($row['flags'] && !isset($row['correction'])) WorkflowGuard::reject('Unresolved attendance exceptions remain.');
                $sheet->update(['status'=>'approved', 'approved_by'=>$actor->id, 'approved_at'=>now(), 'version'=>$sheet->version + 1]);
            } else abort(422);
            $this->event($sheet, $actor, $action, $note, ['version'=>$sheet->version, 'dates'=>$sheet->returned_dates, 'snapshot'=>$sheet->snapshot]);
            return $sheet;
        });
    }

    public function correct(User $actor, WeeklyTimesheet $candidate, array $data): void
    {
        DB::transaction(function () use ($actor, $candidate, $data) {
            Employee::query()->lockForUpdate()->findOrFail($candidate->employee_id);
            $sheet = WeeklyTimesheet::query()->lockForUpdate()->findOrFail($candidate->id);
            abort_unless(WorkflowAccess::selfService($actor, $sheet->employee_id) || $actor->hasRole('hr_admin'), 403);
            if ($sheet->status !== 'returned' || (int) $sheet->version !== (int) $data['version']
                || !in_array($data['work_date'], $sheet->returned_dates ?? [], true)) WorkflowGuard::reject('This date is not awaiting correction. Refresh the timesheet.');
            $row = collect($sheet->snapshot)->firstWhere('date', $data['work_date']);
            $in = !empty($data['proposed_in']) ? CarbonImmutable::parse($data['proposed_in'], $row['timezone'])->utc() : null;
            $out = !empty($data['proposed_out']) ? CarbonImmutable::parse($data['proposed_out'], $row['timezone'])->utc() : null;
            if (($in && !$out) || ($out && !$in)) WorkflowGuard::reject('Provide both corrected times, or leave both blank to keep recorded hours.');
            if ($in && ($out->lessThanOrEqualTo($in) || $out->timestamp - $in->timestamp > 86400
                || $in->lessThan(CarbonImmutable::parse($row['starts_at'])->subHours(4))
                || $out->greaterThan(CarbonImmutable::parse($row['ends_at'])->addHours(4)))) WorkflowGuard::reject('Corrected times must be chronological, within 24 hours, and within four hours of the shift.');
            $correction = TimesheetCorrection::query()->create([
                'weekly_timesheet_id'=>$sheet->id, 'work_date'=>$data['work_date'], 'return_version'=>$sheet->correction_cycle ?? $sheet->version,
                'reason'=>$data['reason'], 'proposed_in_utc'=>$in, 'proposed_out_utc'=>$out, 'actor_id'=>$actor->id, 'created_at'=>now(),
            ]);
            // correction_revision in review forms detects new proposals without changing the return cycle.
            $this->event($sheet, $actor, 'correction', $data['reason'], ['correction_id'=>$correction->id]);
        });
    }
    private function save(?WeeklyTimesheet $sheet, int $employee, int $team, string $week, array $values): WeeklyTimesheet
    {
        if ($sheet) { $sheet->update($values); return $sheet; }
        return WeeklyTimesheet::query()->create(['employee_id'=>$employee, 'team_id'=>$team, 'week_start'=>$week, ...$values]);
    }
    private function event(WeeklyTimesheet $sheet, User $actor, string $action, string $note, array $payload): void
    {
        WorkflowEvent::query()->create(['weekly_timesheet_id'=>$sheet->id, 'actor_id'=>$actor->id,
            'action'=>$action, 'note'=>$note, 'payload'=>$payload, 'created_at'=>now()]);
    }
}
