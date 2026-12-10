<?php
namespace App\Http\Controllers;
use App\Domain\Workflows\ApprovalInbox;
use App\Domain\Workflows\PendingTasks;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class ApprovalController extends Controller
{
    public function index(Request $request, ApprovalInbox $inbox, PendingTasks $tasks, AttendanceCaseController $attendanceCases)
    {
        $personal = $request->user()->hasRole('employee') && !\App\Domain\Workflows\WorkflowAccess::groupTeams($request->user())->exists();
        $data=$request->validate([
            'tab'=>['nullable',Rule::in($personal ? ['pending','attendance'] : ['pending','attendance','history','all'])],
            'kind'=>['nullable',Rule::in(['leave','payroll','attendance'])]
        ]);
        $tab=$data['tab'] ?? ($request->user()->hasRole('executive') ? 'all' : 'pending');
        $monitor=$tab==='all';
        $history=$tab==='history';
        $attendance=$tab==='attendance';
        $summary=$tasks->summary($request->user());
        $request->attributes->set('hrm.pending_tasks.'.$request->user()->id,$summary);
        $view=['title'=>$personal ? 'My Tasks' : 'Task', 'tab'=>$tab,
            'personal'=>$personal, 'history'=>$history, 'monitor'=>$monitor, 'taskRoute'=>$summary['route'], 'counts'=>$summary['counts']];
        if ($attendance) {
            // The same scoped data and request form are used by the original attendance route.
            $view=array_merge($view,$attendanceCases->viewData($request));
        } else {
            $query=($history || $monitor) ? $inbox->query($request->user(),$history,$monitor) : $tasks->query($request->user());
            if ($kind=$data['kind'] ?? '') $query->where('kind',$kind);
            $view['items']=$query->orderBy(($history || $monitor) ? 'queue.updated_at' : 'tasks.updated_at')->orderBy('kind')
                ->orderBy(($history || $monitor) ? 'queue.id' : 'tasks.id')->paginate(25)->withQueryString();
        }
        return view('workflows.approvals.index',$view);
    }
}
