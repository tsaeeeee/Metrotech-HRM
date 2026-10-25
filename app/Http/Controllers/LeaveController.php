<?php
namespace App\Http\Controllers;

use App\Domain\Workflows\{LeaveManager, AnnualLeave, AllowanceManager, CaseLeave};
use App\Domain\Workflows\WorkflowAccess;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveCaseAllowance;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LeaveController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['status'=>['nullable',Rule::in(['pending','reviewed','approved','rejected','cancelled'])], 'balance_date'=>['nullable','date_format:Y-m-d'], 'balance_type'=>['nullable',Rule::in(array_keys(LeaveRequest::TYPES))]]);
        $query = LeaveRequest::query()->with(['employee','team']);
        WorkflowAccess::scope($query, $request->user());
        $query->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status));
        $employees = $request->user()->hasRole('hr_admin')
            ? Employee::query()->where('is_active', true)->whereHas('currentMembership')->orderBy('full_name')->get()
            : ($request->user()->hasRole('executive') ? collect() : $request->user()->employee()->where('is_active', true)->get());
        $balanceDate = $data['balance_date'] ?? now('Asia/Jakarta')->toDateString();
        $people = Employee::query()->where('is_active',true)->orderBy('full_name');
        $user = $request->user();
        if (!$user->hasRole('hr_admin') && !$user->hasRole('executive')) {
            $people->where(function ($q) use ($user) {
                $q->where('user_id',$user->id);
                if ($user->hasRole('team_lead')) $q->orWhereHas('currentMembership',fn ($m) => $m->whereIn('team_id',$user->leadTeams()->select('teams.id')));
            });
        }
        $balanceType=$data['balance_type'] ?? 'annual';
        $caseQuery=LeaveCaseAllowance::query()->with('employee')->whereIn('employee_id',(clone $people)->select('employees.id'))->where('type',$balanceType);
        $cases=$caseQuery->orderByDesc('event_date')->paginate(15,['*'],'case_page')->withQueryString();
        $balances = $people->paginate(15,['*'],'balance_page')->withQueryString();
        $balances->through(function ($employee) use ($balanceDate) {
            $annual = app(AnnualLeave::class);
            $allowance = $annual->allowance($employee,$balanceDate);
            return ['employee'=>$employee,'allowance'=>$allowance,'usage'=>$allowance ? $annual->usage($allowance) : null];
        });
        return view('workflows.leave.index', ['title'=>'Leave', 'leaves'=>$query->latest('id')->paginate(25)->withQueryString(),
            'employees'=>$employees,'balances'=>$balances,'balanceDate'=>$balanceDate,'balanceType'=>$balanceType,'cases'=>$cases]);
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
    public function preview(Request $request, AnnualLeave $annual, CaseLeave $cases)
    {
        $data=$request->validate(['employee_id'=>['required','integer'],'type'=>['nullable',Rule::in(array_keys(LeaveRequest::TYPES))],
            'date_from'=>['required','date_format:Y-m-d'],'date_to'=>['required','date_format:Y-m-d','after_or_equal:date_from'],
            'event_date'=>['nullable','date_format:Y-m-d']]);
        $data['type'] ??= 'annual';
        $employee=Employee::query()->findOrFail($data['employee_id']);
        abort_unless($request->user()->hasRole('hr_admin') || WorkflowAccess::selfService($request->user(),$employee->id),403);
        if (\Carbon\CarbonImmutable::parse($data['date_from'])->diffInDays($data['date_to']) > ($data['type']==='annual' ? 89 : 365)) \App\Domain\Workflows\WorkflowGuard::reject('The selected date range is too long.');
        if ($data['type']==='annual') return response()->json([...$annual->check($employee,$data['date_from'],$data['date_to']),'unit'=>'working','requires_confirmation'=>false]);
        if (\App\Domain\Workflows\LeavePolicy::needsVerification($data['type']) && empty($data['event_date'])) \App\Domain\Workflows\WorkflowGuard::reject('Enter the event date to check its remaining entitlement.');
        $result=$cases->check($employee,$data); unset($result['grant']);
        return response()->json($result);
    }
    public function allowanceLookup(Request $request, CaseLeave $cases)
    {
        abort_unless($request->user()->hasRole('hr_admin'),403);
        $data=$request->validate(['employee_id'=>['required','integer',Rule::exists('employees','id')],
            'type'=>['required',Rule::in(array_keys(LeaveRequest::TYPES))], 'event_date'=>['nullable','date_format:Y-m-d'],
            'period_from'=>['nullable','date_format:Y-m-d']]);
        $grant=$data['type']==='annual'
            ? \App\Models\LeaveAllowance::query()->where('employee_id',$data['employee_id'])->whereDate('period_from',$data['period_from'] ?? '0001-01-01')->first()
            : (!empty($data['event_date']) ? $cases->find($data['employee_id'],$data['type'],$data['event_date']) : null);
        return response()->json(['allowance'=>$grant ? [...$grant->only(['version','entitlement','carryover','opening_used','legacy_reviewed','supporting_reference']),
            'period_from'=>$grant->period_from?->toDateString(),'period_to'=>$grant->period_to?->toDateString()] : null]);
    }
    public function allowance(Request $request, AllowanceManager $manager, CaseLeave $cases)
    {
        abort_unless($request->user()->hasRole('hr_admin'),403);
        $request->merge(['type'=>$request->input('type','annual')]);
        $annual=$request->input('type')==='annual';
        $data=$request->validate([
            'type'=>['required',Rule::in(array_keys(LeaveRequest::TYPES))],
            'employee_id'=>['required','integer',Rule::exists('employees','id')], 'version'=>['required','integer','min:0'],
            'event_date'=>[$annual ? 'nullable' : 'required','date_format:Y-m-d'],
            'period_from'=>[$annual ? 'required' : 'nullable','date_format:Y-m-d'],
            'period_to'=>[$annual ? 'required' : 'nullable','date_format:Y-m-d','after_or_equal:period_from'],
            'entitlement'=>['required','integer','min:'.($annual ? 12 : 1),'max:366'],
            'carryover'=>[$annual ? 'required' : 'nullable','integer','min:0','max:366'],
            'opening_used'=>['required','integer','min:0','max:732'], 'legacy_reviewed'=>['sometimes','boolean'],
            'supporting_reference'=>['nullable','string','max:255'],'reason'=>['required','string','min:3','max:2000'],
        ]);
        if ($annual) $manager->save($request->user(),$data); else $cases->save($request->user(),$data);
        return redirect()->route('leave.index',['balance_date'=>$data['period_from'] ?? now('Asia/Jakarta')->toDateString(),'balance_type'=>$data['type']])->with('success','Leave allowance saved.');
    }
    public function show(Request $request, LeaveRequest $leave)
    {
        abort_unless(WorkflowAccess::view($request->user(), $leave->employee_id, $leave->team_id), 403);
        $leave->load(['employee','team','events.actor']);
        return view('workflows.leave.show', [
            'title'=>'Leave Request', 'leave'=>$leave,
            'reviewer'=>WorkflowAccess::review($request->user(), $leave->employee_id, $leave->team_id),
            'owner'=>WorkflowAccess::decide($request->user(), $leave->employee_id),
            'caseBalance'=>$leave->type !== 'annual' ? app(CaseLeave::class)->usage($leave->employee_id,$leave->type,$leave->event_date?->toDateString() ?? $leave->date_from->toDateString(),app(CaseLeave::class)->find($leave->employee_id,$leave->type,$leave->event_date?->toDateString() ?? $leave->date_from->toDateString())) : null,
            'own'=>WorkflowAccess::selfService($request->user(), $leave->employee_id),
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
