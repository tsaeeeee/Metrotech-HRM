<?php
namespace App\Http\Controllers;

use App\Domain\Workflows\TimesheetManager;
use App\Domain\Workflows\WeekSummary;
use App\Domain\Workflows\WorkflowAccess;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\ShiftAssignment;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\WeeklyTimesheet;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class TimesheetController extends Controller
{
    public function index(Request $request)
    {
        $week = $this->week($request);
        $end = CarbonImmutable::parse($week)->addDays(6)->toDateString();
        $pairs = collect();
        foreach ([
            ShiftAssignment::query()->whereDate('work_date', '>=', $week)->whereDate('work_date', '<=', $end),
            WeeklyTimesheet::query()->whereDate('week_start', $week),
            LeaveRequest::query()->where('status', 'approved')->whereDate('date_from', '<=', $end)->whereDate('date_to', '>=', $week),
            TeamMembership::query()->whereNull('ended_at'),
        ] as $query) {
            WorkflowAccess::scope($query, $request->user());
            $pairs = $pairs->concat($query->select(['employee_id','team_id'])->distinct()->get());
        }
        $pairs = $pairs->unique(fn ($p) => $p->employee_id.'-'.$p->team_id)->sortBy('employee_id')->values();
        $page = max(1, (int) $request->query('page', 1));
        $visible = $pairs->slice(($page - 1) * 30, 30);
        $employees = Employee::query()->whereIn('id', $visible->pluck('employee_id'))->get()->keyBy('id');
        $teams = Team::query()->whereIn('id', $visible->pluck('team_id'))->get()->keyBy('id');
        $sheets = WeeklyTimesheet::query()->whereDate('week_start', $week)->whereIn('employee_id', $visible->pluck('employee_id'))->get()
            ->keyBy(fn ($s) => $s->employee_id.'-'.$s->team_id);
        $items = $visible->map(fn ($p) => ['employee'=>$employees[$p->employee_id], 'team'=>$teams[$p->team_id], 'sheet'=>$sheets->get($p->employee_id.'-'.$p->team_id)]);
        $queue = WeeklyTimesheet::query()->with(['employee','team']);
        WorkflowAccess::scope($queue, $request->user());
        if (config('company_policy.enabled')) {
            $inbox = app(\App\Domain\Workflows\ApprovalInbox::class)->query($request->user())->where('kind','timesheet')->reorder()->select('queue.id');
            $queue->whereIn('id',$inbox);
        } else {
            $queue->whereIn('status', $request->user()->hasRole('executive') ? ['pending'] : ['submitted','returned','reopened']);
        }
        return view('workflows.timesheets.index', [
            'title'=>'Timesheets', 'week'=>CarbonImmutable::parse($week),
            'items'=>new LengthAwarePaginator($items, $pairs->count(), 30, $page, ['path'=>route('timesheets.index'), 'query'=>['week'=>$week]]),
            'queue'=>$queue->orderBy('week_start')->limit(30)->get(),
        ]);
    }
    public function show(Request $request, Employee $employee, Team $team, WeekSummary $builder)
    {
        abort_unless(WorkflowAccess::timesheet($request->user(), $employee->id, $team->id), 403);
        $week = $this->week($request);
        $summary = $builder->build($employee->id, $team->id, $week);
        $sheet = WeeklyTimesheet::query()->with(['events.actor','corrections.actor'])->where('employee_id', $employee->id)
            ->where('team_id', $team->id)->whereDate('week_start', $week)->first();
        $rows = $sheet && (in_array($sheet->status, ['submitted','pending','approved']) || hash_equals($sheet->source_hash, $summary['hash'])) ? $sheet->snapshot : $summary['rows'];
        return view('workflows.timesheets.show', [
            'title'=>'Weekly Timesheet', 'employee'=>$employee, 'team'=>$team, 'week'=>CarbonImmutable::parse($week),
            'summary'=>$summary, 'sheet'=>$sheet, 'rows'=>$rows,
            'reviewer'=>WorkflowAccess::review($request->user(), $employee->id, $team->id),
            'owner'=>WorkflowAccess::decide($request->user(), $employee->id, $team->id, $sheet?->reviewed_by),
            'own'=>WorkflowAccess::selfService($request->user(),$employee->id),
            'canCorrect'=>WorkflowAccess::selfService($request->user(), $employee->id) || $request->user()->hasRole('hr_admin'),
        ]);
    }
    public function transition(Request $request, Employee $employee, Team $team, TimesheetManager $manager)
    {
        $week = $this->week($request);
        $data = $request->validate([
            'version'=>['required','integer','min:0'], 'correction_revision'=>['required','integer','min:0'],
            'source_hash'=>['required','string','size:64'],
            'action'=>['required',Rule::in(['send_review','request_change','submit','return','approve','reopen'])],
            'note'=>['nullable','string','max:2000'], 'dates'=>['nullable','array','max:7'],
            'dates.*'=>['required','date_format:Y-m-d'],
            'work_date'=>['nullable','date_format:Y-m-d'], 'reason'=>['nullable','string','min:3','max:2000'],
            'proposed_in'=>['nullable','date_format:Y-m-d\\TH:i'], 'proposed_out'=>['nullable','date_format:Y-m-d\\TH:i'],
        ]);
        $manager->transition($request->user(), $employee, $team->id, $week, $data);
        return redirect()->route('timesheets.show', [$employee, $team, 'week'=>$week])->with('success', 'Timesheet updated.');
    }
    public function correct(Request $request, WeeklyTimesheet $timesheet, TimesheetManager $manager)
    {
        $data = $request->validate([
            'version'=>['required','integer','min:1'], 'work_date'=>['required','date_format:Y-m-d'],
            'reason'=>['required','string','min:3','max:2000'],
            'proposed_in'=>['nullable','date_format:Y-m-d\TH:i'], 'proposed_out'=>['nullable','date_format:Y-m-d\TH:i'],
        ]);
        $manager->correct($request->user(), $timesheet, $data);
        return redirect()->route('timesheets.show', [$timesheet->employee_id, $timesheet->team_id, 'week'=>$timesheet->week_start->toDateString()])->with('success','Correction saved for review. Original attendance is unchanged.');
    }
    private function week(Request $request): string
    {
        $data = $request->validate(['week'=>['nullable','date_format:Y-m-d']]);
        return CarbonImmutable::parse($data['week'] ?? now('Asia/Jakarta')->toDateString(), 'Asia/Jakarta')->startOfWeek()->toDateString();
    }
}
