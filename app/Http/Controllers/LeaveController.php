<?php
namespace App\Http\Controllers;

use App\Domain\Workflows\LeaveManager;
use App\Domain\Workflows\WorkflowAccess;
use App\Models\Employee;
use App\Models\LeaveRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LeaveController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['status'=>['nullable',Rule::in(['pending','reviewed','approved','rejected','cancelled'])]]);
        $query = LeaveRequest::query()->with(['employee','team']);
        WorkflowAccess::scope($query, $request->user());
        $query->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status));
        $employees = $request->user()->hasRole('hr_admin')
            ? Employee::query()->where('is_active', true)->whereHas('currentMembership')->orderBy('full_name')->get()
            : $request->user()->employee()->where('is_active', true)->get();
        return view('workflows.leave.index', ['title'=>'Leave', 'leaves'=>$query->latest('id')->paginate(25)->withQueryString(), 'employees'=>$employees]);
    }
    public function store(Request $request, LeaveManager $manager)
    {
        $data = $request->validate([
            'employee_id'=>['required','integer',Rule::exists('employees','id')],
            'type'=>['required',Rule::in(array_keys(LeaveRequest::TYPES))],
            'date_from'=>['required','date_format:Y-m-d'], 'date_to'=>['required','date_format:Y-m-d','after_or_equal:date_from'],
            'reason'=>['required','string','min:3','max:2000'],
        ]);
        $leave = $manager->request($request->user(), $data);
        return redirect()->route('leave.show', $leave)->with('success', 'Leave request submitted.');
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
            'note'=>['nullable','string','max:2000'],
        ]);
        $manager->transition($request->user(), $leave, $data);
        return redirect()->route('leave.show', $leave)->with('success', 'Leave request updated.');
    }
}
