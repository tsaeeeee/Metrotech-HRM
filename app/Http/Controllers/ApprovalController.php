<?php
namespace App\Http\Controllers;
use App\Domain\Workflows\ApprovalInbox;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class ApprovalController extends Controller
{
    public function index(Request $request, ApprovalInbox $inbox)
    {
        $data=$request->validate(['tab'=>['nullable',Rule::in(['pending','history'])],'kind'=>['nullable',Rule::in(['leave','timesheet','changes'])]]);
        $query=$inbox->query($request->user(),($data['tab'] ?? 'pending')==='history');
        $kind=$data['kind'] ?? '';
        if ($kind==='changes') $query->where('kind','timesheet')->where('changes','>',0);
        elseif ($kind) $query->where('kind',$kind);
        $pending=$inbox->query($request->user());
        return view('workflows.approvals.index',['title'=>'Task Review',
            'items'=>$query->orderBy('queue.updated_at')->orderBy('kind')->orderBy('queue.id')->paginate(25)->withQueryString(),
            'payrollCount'=>in_array($request->user()->role,['hr_admin','executive'],true) ? \App\Models\PayrollEntry::where('status','submitted')->count() : null,
            'counts'=>['leave'=>(clone $pending)->where('kind','leave')->count(),'timesheet'=>(clone $pending)->where('kind','timesheet')->count()]]);
    }
}
