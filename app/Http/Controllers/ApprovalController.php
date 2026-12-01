<?php
namespace App\Http\Controllers;
use App\Domain\Workflows\ApprovalInbox;
use App\Domain\Workflows\PendingTasks;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class ApprovalController extends Controller
{
    public function index(Request $request, ApprovalInbox $inbox, PendingTasks $tasks)
    {
        $personal = $request->user()->hasRole('employee') && !\App\Domain\Workflows\WorkflowAccess::groupTeams($request->user())->exists();
        $data=$request->validate(['tab'=>['nullable',Rule::in($personal ? ['pending'] : ['pending','history'])],'kind'=>['nullable',Rule::in(['leave','timesheet','changes','payroll','attendance'])]]);
        $history = ($data['tab'] ?? 'pending') === 'history';
        $query = $history ? $inbox->query($request->user(), true) : $tasks->query($request->user());
        $kind=$data['kind'] ?? '';
        if ($kind==='changes') $query->where('kind','timesheet')->where('changes','>',0);
        elseif ($kind) $query->where('kind',$kind);
        $summary = $tasks->summary($request->user());
        return view('workflows.approvals.index',['title'=>$personal ? 'My Tasks' : 'Task Review',
            'items'=>$query->orderBy($history ? 'queue.updated_at' : 'tasks.updated_at')->orderBy('kind')
                ->orderBy($history ? 'queue.id' : 'tasks.id')->paginate(25)->withQueryString(),
            'personal'=>$personal, 'history'=>$history, 'taskRoute'=>$summary['route'], 'counts'=>$summary['counts']]);
    }
}
