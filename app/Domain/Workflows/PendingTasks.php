<?php

namespace App\Domain\Workflows;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PendingTasks
{
    public function query(User $user): Builder
    {
        // Reuse the review inbox's ownership and managed-team boundaries.
        $reviews = DB::query()->fromSub(app(ApprovalInbox::class)->query($user), 'reviews')
            ->select('reviews.*')
            ->selectRaw('? AS action_label', [$user->hasRole('executive') ? 'Review approval' : 'Review request']);
        if (!config('company_policy.enabled') && !in_array($user->role, ['hr_admin', 'executive', 'team_lead'], true)) {
            $reviews->whereRaw('1 = 0');
        }

        // A returned/reopened personal timesheet is a task for its owner, not an approval.
        $personal = DB::table('weekly_timesheets as w')
            ->join('employees as e', 'e.id', '=', 'w.employee_id')
            ->join('teams as t', 't.id', '=', 'w.team_id')
            ->where('w.employee_id', $user->employee()->value('id') ?? 0)
            ->whereIn('w.status', ['returned', 'reopened'])
            ->selectRaw("w.id, w.employee_id, w.team_id, 'weekly' AS detail, w.status,
                w.week_start AS starts, w.week_start AS ends, w.updated_at, 'timesheet' AS kind,
                (SELECT COUNT(*) FROM timesheet_corrections WHERE weekly_timesheet_id = w.id) AS changes,
                e.full_name, e.employee_number, t.name AS team_name,
                CASE WHEN w.status = 'returned' THEN 'Correct / resubmit week' ELSE 'Resubmit week' END AS action_label");
        if ($user->hasRole('executive')) {
            $personal->whereRaw('1 = 0');
        }

        // Only metadata is selected: salary payloads and PDF passwords stay out of task lists.
        $payroll = DB::table('payroll_entries as p')
            ->join('employees as e', 'e.id', '=', 'p.employee_id')
            ->selectRaw("p.id, p.employee_id, NULL AS team_id, 'payroll' AS detail, p.status,
                p.period AS starts, p.period AS ends, p.updated_at, 'payroll' AS kind, 0 AS changes,
                e.full_name, e.employee_number, NULL AS team_name,
                CASE WHEN p.status = 'submitted' THEN 'Review approval'
                    WHEN p.status = 'draft' THEN 'Complete / submit draft'
                    WHEN p.status = 'approved' THEN 'Confirm payment'
                    WHEN p.delivery_status = 'ready' THEN 'Send payslip'
                    ELSE 'Check email delivery' END AS action_label");
        if ($user->hasRole('executive')) {
            $payroll->where('p.status', 'submitted')->where('p.created_by', '<>', $user->id)
                ->where('p.employee_id', '<>', $user->employee()->value('id') ?? 0);
        } elseif ($user->hasRole('hr_admin')) {
            $payroll->where(function (Builder $q) {
                $q->whereIn('p.status', ['draft', 'approved'])
                    ->orWhere(function (Builder $q) {
                        $q->where('p.status', 'paid')->where(function (Builder $q) {
                            $q->whereIn('p.delivery_status', ['ready', 'uncertain'])
                                ->orWhere(function (Builder $q) {
                                    $q->where('p.delivery_status', 'sending')
                                        ->where('p.delivery_started_at', '<=', now()->subMinutes(5));
                                });
                        });
                    });
            });
        } else {
            $payroll->whereRaw('1 = 0');
        }

        if (config('company_policy.enabled')) {
            $caseTasks=DB::table('attendance_cases as c')->join('employees as e','e.id','=','c.employee_id')->join('teams as t','t.id','=','c.team_id')
                ->where('t.is_active',true)->where('c.employee_id','!=',$user->employee()->value('id') ?? 0)
                ->where(function ($q) use ($user) {
                    if ($user->hasRole('team_lead')) $q->where(fn ($first) => $first->where('c.status','pending')->whereIn('c.team_id',$user->leadTeams()->select('teams.id')));
                    $q->orWhere(fn ($final) => $final->where('c.status','reviewed')->where('c.reviewed_by','!=',$user->id)
                        ->where('c.requested_by','!=',$user->id)->whereIn('c.team_id',WorkflowAccess::groupTeams($user)->select('teams.id')));
                })->selectRaw("c.id,c.employee_id,c.team_id,c.kind AS detail,c.status,c.work_date AS starts,c.work_date AS ends,c.updated_at,
                    'attendance' AS kind,0 AS changes,e.full_name,e.employee_number,t.name AS team_name,
                    CASE WHEN c.status='pending' THEN 'Review request' ELSE 'Final approval' END AS action_label");
            $reviews->unionAll($caseTasks);
        }
        $query = DB::query()->fromSub($reviews->unionAll($personal)->unionAll($payroll), 'tasks');
        if (!$user->is_active || $user->employee()->where('is_active', false)->exists()
            || !in_array($user->role, ['hr_admin', 'executive', 'team_lead', 'employee'], true)) {
            $query->whereRaw('1 = 0');
        }
        return $query;
    }

    public function summary(User $user): array
    {
        $counts = ['leave' => 0, 'timesheet' => 0, 'payroll' => 0];
        if (config('company_policy.enabled')) $counts['attendance'] = 0;
        foreach ($this->query($user)->selectRaw('kind, COUNT(*) AS total')->groupBy('kind')->get() as $row) {
            $counts[$row->kind] = (int) $row->total;
        }
        return ['total' => array_sum($counts), 'counts' => $counts,
            'route' => $user->hasRole('employee') ? 'tasks.index' : 'approvals.index'];
    }
}
