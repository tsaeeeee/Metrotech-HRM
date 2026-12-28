<?php

namespace App\Support;

use App\Models\AttendanceSession;
use App\Models\DashboardNote;
use App\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class AttendanceDashboard
{
    /**
     * Every count represents a scheduled assignment, not an invented employee punch.
     * Unpunched shifts that have not ended are Awaiting, never Missing.
     */
    public function forPeriod(string $period, CarbonImmutable $today, CarbonImmutable $month, ?CarbonImmutable $customFrom = null, ?CarbonImmutable $customTo = null): array
    {
        $from = match ($period) {
            'today' => $today,
            'month' => $month->startOfMonth(),
            default => $today->subDays(6),
        };
        $to = $period === 'month' ? $month->endOfMonth() : $today;

        if ($period === 'custom') {
            if (!$customFrom || !$customTo || $customTo->lt($customFrom) || $customFrom->diffInDays($customTo) > 365) throw new \InvalidArgumentException('Invalid custom range.');
            $from=$customFrom; $to=$customTo;
        }

        // Daily trend across all teams. Future dates have no observed completion count.
        $trend = [];
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $trend[$day->toDateString()] = [
                'date' => $day->toDateString(), 'label' => $day->format('d M'),
                'present' => $day->gt($today) ? null : 0,
                'completed' => $day->gt($today) ? null : 0,
                'scheduled' => 0, 'open' => 0, 'review' => 0, 'missing' => 0, 'awaiting' => 0,
            ];
        }

        $teams = Team::query()->orderBy('name')->get(['id', 'name', 'code']);
        $rows = [];
        foreach ($teams as $team) {
            $rows[$team->id] = [
                'id' => $team->id, 'name' => $team->name,
                'completed' => 0, 'open' => 0, 'review' => 0,
                'missing' => 0, 'awaiting' => 0,
            ];
        }

        $now = CarbonImmutable::now('UTC');
        $classify="CASE WHEN at.status IN ('valid','corrected') THEN 'completed' WHEN at.status = 'open' THEN 'open' WHEN at.status IN ('insufficient_hours','needs_review') THEN 'review' WHEN sa.ends_at_utc < ? THEN 'missing' ELSE 'awaiting' END";
        $assignments = DB::table('shift_assignments as sa')
            ->leftJoin('attendance_sessions as at', 'at.shift_assignment_id', '=', 'sa.id')
            ->where('sa.status', 'scheduled')->whereBetween('sa.work_date', [$from->toDateString(), $to->toDateString().' 23:59:59'])
            ->selectRaw("sa.team_id, SUBSTR(sa.work_date,1,10) AS day, $classify AS bucket, COUNT(*) AS total",[$now->format('Y-m-d H:i:s')])
            ->groupBy('sa.team_id','day','bucket')->get();
        foreach ($assignments as $group) {
            if (!isset($rows[$group->team_id])) continue;
            $key=$group->bucket; $count=(int)$group->total; $date=$group->day;
            $rows[$group->team_id][$key]+=$count;
            $trend[$date]['scheduled']+=$count;
            if ($key!=='completed' || $trend[$date]['completed']!==null) $trend[$date][$key]+=$count;
        }

        // Count once per session, including open shifts. Preserve separate
        // schedule/completion metrics on the planned roster date.
        foreach ($this->presence($from, $to) as $date => $count) {
            $trend[$date]['present'] = $count;
        }

        $totals = array_fill_keys(['completed','open','review','missing','awaiting'], 0);
        foreach ($rows as $row) {
            foreach ($totals as $key => $_) {
                $totals[$key] += $row[$key];
            }
        }


        return [
            'chartRows' => array_values($rows),
            'chartTotals' => $totals,
            'attendanceTrend' => array_values($trend),
            'calendarDaily' => $this->calendarMonth($month),
            'calendarNotes' => DashboardNote::query()
                ->whereBetween('note_date', [$month->startOfMonth()->toDateString(),$month->endOfMonth()->toDateString()])
                ->get()->mapWithKeys(fn ($note) => [$note->note_date->toDateString() => $note->content])->all(),
        ];
    }
    /** Daily elapsed time uses the same local Clock In date as Attendance Records. */
    public function minutes(array $trend, \App\Models\User $viewer): array
    {
        abort_unless($viewer->hasRole('hr_admin') || $viewer->hasRole('executive'), 403);
        if (!$trend) return [];
        $query = AttendanceSession::clockedBetween($trend[0]['date'], $trend[array_key_last($trend)]['date'])
            ->whereNotNull('elapsed_minutes')->where('status', '!=', 'open');
        if (config('company_policy.enabled') && $viewer->hasRole('executive')) {
            $query->whereIn('team_id', \App\Domain\Workflows\WorkflowAccess::groupTeams($viewer)->select('teams.id'));
        }
        $rows = $query->selectRaw(AttendanceSession::LOCAL_DAY.' AS day, employee_id, SUM(elapsed_minutes) AS minutes')
            ->groupBy('day','employee_id')->toBase()->get()->groupBy('employee_id');
        return \App\Models\Employee::whereIn('id', $rows->keys())->orderBy('full_name')->orderBy('id')
            ->get(['id','full_name','employee_number'])->map(fn ($employee) => [
                'name'=>$employee->full_name, 'number'=>$employee->employee_number,
                'daily'=>$rows[$employee->id]->pluck('minutes','day')->all(),
            ])->all();
    }

    private function presence(CarbonImmutable $from, CarbonImmutable $to)
    {
        return AttendanceSession::clockedBetween($from->toDateString(), $to->toDateString())
            ->selectRaw(AttendanceSession::LOCAL_DAY.' AS local_day, count(*) AS total')
            ->groupBy('local_day')->toBase()->pluck('total', 'local_day');
    }

    public function calendarMonth(CarbonImmutable $month): array
    {
        $now = CarbonImmutable::now('UTC');
        $daily = [];
        for ($day = $month->startOfMonth(); $day->lte($month->endOfMonth()); $day = $day->addDay()) {
            $daily[$day->toDateString()] = ['scheduled' => 0, 'completed' => 0, 'issues' => 0];
        }
        $monthShifts = DB::table('shift_assignments as sa')
            ->leftJoin('attendance_sessions as at', 'at.shift_assignment_id', '=', 'sa.id')
            ->where('sa.status','scheduled')
            ->whereBetween('sa.work_date', [$month->startOfMonth()->toDateString(),$month->endOfMonth()->toDateString().' 23:59:59'])
            ->selectRaw("SUBSTR(sa.work_date,1,10) AS day, COUNT(*) AS scheduled,
                SUM(CASE WHEN at.status IN ('valid','corrected') THEN 1 ELSE 0 END) AS completed,
                SUM(CASE WHEN at.status IN ('insufficient_hours','needs_review') OR (at.status IS NULL AND sa.ends_at_utc < ?) THEN 1 ELSE 0 END) AS issues",[$now->format('Y-m-d H:i:s')])
            ->groupBy('day')->get();
        foreach ($monthShifts as $group) $daily[$group->day]=['scheduled'=>(int)$group->scheduled,'completed'=>(int)$group->completed,'issues'=>(int)$group->issues];

        foreach ($this->presence($month->startOfMonth(), $month->endOfMonth()) as $date => $count) {
            $daily[$date]['present'] = $count;
        }

        return $daily;
    }

}


