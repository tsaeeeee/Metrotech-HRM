<?php

namespace App\Support;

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
        $assignments = DB::table('shift_assignments as sa')
            ->leftJoin('attendance_sessions as at', 'at.shift_assignment_id', '=', 'sa.id')
            ->where('sa.status', 'scheduled')
            ->whereBetween('sa.work_date', [$from->toDateString(), $to->toDateString()])
            ->select('sa.team_id', 'sa.work_date', 'sa.ends_at_utc', 'at.status as attendance_status')
            ->get();

        foreach ($assignments as $shift) {
            if (!isset($rows[$shift->team_id])) {
                continue;
            }
            $key = match ($shift->attendance_status) {
                'valid', 'corrected' => 'completed',
                'open' => 'open',
                'insufficient_hours', 'needs_review' => 'review',
                default => CarbonImmutable::parse($shift->ends_at_utc, 'UTC')->lessThan($now)
                    ? 'missing' : 'awaiting',
            };
            $rows[$shift->team_id][$key]++;
            $date = substr($shift->work_date, 0, 10);
            $trend[$date]['scheduled']++;
            if ($key !== 'completed' || $trend[$date]['completed'] !== null) {
                $trend[$date][$key]++;
            }
        }

        $totals = array_fill_keys(['completed','open','review','missing','awaiting'], 0);
        foreach ($rows as $row) {
            foreach ($totals as $key => $_) {
                $totals[$key] += $row[$key];
            }
        }

        $daily = [];
        for ($day = $month->startOfMonth(); $day->lte($month->endOfMonth()); $day = $day->addDay()) {
            $daily[$day->toDateString()] = ['scheduled' => 0, 'completed' => 0, 'issues' => 0];
        }
        $monthShifts = DB::table('shift_assignments as sa')
            ->leftJoin('attendance_sessions as at', 'at.shift_assignment_id', '=', 'sa.id')
            ->where('sa.status','scheduled')
            ->whereBetween('sa.work_date', [$month->startOfMonth()->toDateString(),$month->endOfMonth()->toDateString()])
            ->select('sa.work_date','sa.ends_at_utc','at.status as attendance_status')->get();
        foreach ($monthShifts as $shift) {
            $key = substr($shift->work_date,0,10);
            $daily[$key]['scheduled']++;
            if (in_array($shift->attendance_status, ['valid','corrected'], true)) {
                $daily[$key]['completed']++;
            } elseif (in_array($shift->attendance_status, ['insufficient_hours','needs_review'],true)
                || ($shift->attendance_status === null
                    && CarbonImmutable::parse($shift->ends_at_utc,'UTC')->lessThan($now))) {
                $daily[$key]['issues']++;
            }
        }

        return [
            'chartRows' => array_values($rows),
            'chartTotals' => $totals,
            'attendanceTrend' => array_values($trend),
            'calendarDaily' => $daily,
            'calendarNotes' => DashboardNote::query()
                ->whereBetween('note_date', [$month->startOfMonth()->toDateString(),$month->endOfMonth()->toDateString()])
                ->get()->mapWithKeys(fn ($note) => [$note->note_date->toDateString() => $note->content])->all(),
        ];
    }
}


