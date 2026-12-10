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
            ->selectRaw('? AS action_label', ['Review and approve']);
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
        if ($user->hasRole('hr_admin')) {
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
            })->orWhere(function (Builder $q) use ($user) {
                $q->where('p.status','submitted')->where('p.created_by','!=',$user->id)->where('p.submitted_by','!=',$user->id)
                    ->where('p.employee_id','!=',$user->employee?->id ?? 0)
                    ->whereIn('p.team_id',WorkflowAccess::managedTeams($user)->select('teams.id'));
            });
        } else {
            $payroll->where('p.status','submitted')->where('p.created_by','!=',$user->id)
                ->where('p.submitted_by','!=',$user->id)->where('p.employee_id','!=',$user->employee?->id ?? 0)
                ->whereIn('p.team_id',WorkflowAccess::managedTeams($user)->select('teams.id'));
        }

        $query = DB::query()->fromSub($reviews->unionAll($payroll), 'tasks');
        if (!WorkflowAccess::active($user)
            || !in_array($user->role, ['hr_admin', 'executive', 'team_lead', 'employee'], true)) {
            $query->whereRaw('1 = 0');
        }
        return $query;
    }

    public function summary(User $user): array
    {
        $counts = ['leave' => 0, 'attendance' => 0, 'payroll' => 0];
        foreach ($this->query($user)->selectRaw('kind, COUNT(*) AS total')->groupBy('kind')->get() as $row) {
            $counts[$row->kind] = (int) $row->total;
        }
        return ['total' => array_sum($counts), 'counts' => $counts,
            'route' => $user->hasRole('employee') ? 'tasks.index' : 'approvals.index'];
    }
}
