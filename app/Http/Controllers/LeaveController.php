<?php
namespace App\Http\Controllers;

use App\Domain\Workflows\{LeaveManager, AnnualLeave, AllowanceManager};
use App\Domain\Workflows\WorkflowAccess;
use App\Models\Employee;
use App\Models\LeaveRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LeaveController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['status'=>['nullable',Rule::in(['pending','reviewed','approved','rejected','cancelled'])], 'balance_date'=>['nullable','date_format:Y-m-d']]);
        $query = LeaveRequest::query()->with(['employee','team']);
        WorkflowAccess::scope($query, $request->user());
        $query->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status));
        $employees = $request->user()->hasRole('hr_admin')
            ? Employee::query()->where('is_active', true)->whereHas('currentMembership')->orderBy('full_name')->get()
            : $request->user()->employee()->where('is_active', true)->get();
        $balanceDate = $data['balance_date'] ?? now('Asia/Jakarta')->toDateString();
        $people = Employee::query()->where('is_active',true)->orderBy('full_name');
        $user = $request->user();
        if (!$user->hasRole('hr_admin') && !$user->hasRole('executive')) {
            $people->where(function ($q) use ($user) {
                $q->where('user_id',$user->id);
                if ($user->hasRole('team_lead')) $q->orWhereHas('currentMembership',fn ($m) => $m->whereIn('team_id',$user->leadTeams()->select('teams.id')));
            });
        }
        $balances = $people->paginate(15,['*'],'balance_page')->withQueryString();
        $balances->through(function ($employee) use ($balanceDate) {
            $annual = app(AnnualLeave::class);
            $allowance = $annual->allowance($employee,$balanceDate);
            return ['employee'=>$employee,'allowance'=>$allowance,'usage'=>$allowance ? $annual->usage($allowance) : null];
        });
        return view('workflows.leave.index', ['title'=>'Leave', 'leaves'=>$query->latest('id')->paginate(25)->withQueryString(),
            'employees'=>$employees,'balances'=>$balances,'balanceDate'=>$balanceDate]);
    }
    public function store(Request $request, LeaveManager $manager)
    {
        $data = $request->validate([
            'employee_id'=>['required','integer',Rule::exists('employees','id')],
            'type'=>['required',Rule::in(array_keys(LeaveRequest::TYPES))],
            'date_from'=>['required','date_format:Y-m-d'], 'date_to'=>['required','date_format:Y-m-d','after_or_equal:date_from'],
            'reason'=>['required','string','min:3','max:2000'],
            'event_date'=>['nullable','date_format:Y-m-d'], 'supporting_reference'=>['nullable','string','max:255'],
        ]);
        $leave = $manager->request($request->user(), $data);
        return redirect()->route('leave.show', $leave)->with('success', 'Leave request submitted.');
    }
    public function preview(Request $request, AnnualLeave $annual)
    {
        $data = $request->validate(['employee_id'=>['required','integer'], 'date_from'=>['required','date_format:Y-m-d'],
            'date_to'=>['required','date_format:Y-m-d','after_or_equal:date_from']]);
        $employee = Employee::query()->findOrFail($data['employee_id']);
        abort_unless($request->user()->hasRole('hr_admin') || WorkflowAccess::own($request->user(),$employee->id),403);
        if (\Carbon\CarbonImmutable::parse($data['date_from'])->diffInDays($data['date_to']) > 89) \App\Domain\Workflows\WorkflowGuard::reject('Choose up to 90 calendar days.');
        return response()->json($annual->check($employee,$data['date_from'],$data['date_to']));
    }
    public function allowance(Request $request, AllowanceManager $manager)
    {
        abort_unless($request->user()->hasRole('hr_admin'),403);
        $data = $request->validate([
            'employee_id'=>['required','integer',Rule::exists('employees','id')], 'version'=>['required','integer','min:0'],
            'period_from'=>['required','date_format:Y-m-d'], 'period_to'=>['required','date_format:Y-m-d','after:period_from'],
            'entitlement'=>['required','integer','min:12','max:366'], 'carryover'=>['required','integer','min:0','max:366'],
            'opening_used'=>['required','integer','min:0','max:732'], 'legacy_reviewed'=>['sometimes','boolean'],
            'reason'=>['required','string','min:3','max:2000'],
        ]);
        $manager->save($request->user(),$data);
        return redirect()->route('leave.index',['balance_date'=>$data['period_from']])->with('success','Annual leave allowance saved.');
    }
    public function show(Request $request, LeaveRequest $leave)
    {
        abort_unless(WorkflowAccess::view($request->user(), $leave->employee_id, $leave->team_id), 403);
        $leave->load(['employee','team','events.actor']);
        return view('workflows.leave.show', [
            'title'=>'Leave Request', 'leave'=>$leave,
            'reviewer'=>WorkflowAccess::review($request->user(), $leave->employee_id, $leave->team_id),
            'owner'=>WorkflowAccess::decide($request->user(), $leave->employee_id),
            'own'=>WorkflowAccess::own($request->user(), $leave->employee_id),
        ]);
    }
    public function transition(Request $request, LeaveRequest $leave, LeaveManager $manager)
    {
        $data = $request->validate([
            'version'=>['required','integer','min:1'], 'action'=>['required',Rule::in(['review','approve','reject','cancel'])],
            'note'=>['nullable','string','max:2000'], 'basis_verified'=>['sometimes','boolean'],
        ]);
        $manager->transition($request->user(), $leave, $data);
        return redirect()->route('leave.show', $leave)->with('success', 'Leave request updated.');
    }
}
