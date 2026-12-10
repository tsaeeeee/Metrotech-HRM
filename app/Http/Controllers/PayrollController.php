<?php
namespace App\Http\Controllers;
use App\Domain\Payroll\{PayrollManager, PayslipDelivery, PayslipPdf, PayslipBatch};
use App\Models\{Employee, PayrollEntry};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PayrollController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['period'=>['nullable','regex:/^(all|[0-9]{4}-(0[1-9]|1[0-2]))$/'],'status'=>['nullable',Rule::in(['draft','submitted','approved','paid','void'])]]);
        $manager = in_array($request->user()->role,['hr_admin','executive'],true) || \App\Domain\Workflows\WorkflowAccess::managedTeams($request->user())->exists();
        $period = $request->has('period') ? ($data['period'] ?? 'all') : now('Asia/Jakarta')->format('Y-m');
        $query = PayrollEntry::with('employee');
        if ($period !== 'all') $query->where('period',$period);
        app(PayrollManager::class)->scope($query,$request->user());
        if ($data['status'] ?? '') $query->where('status',$data['status']);
        return view('payroll.index',['title'=>'Payroll','entries'=>$query->orderBy('id')->paginate(25)->withQueryString(), 'period'=>$period, 'manager'=>$manager]);
    }
    public function emailPreview(Request $request, PayslipBatch $batch)
    {
        $data = $request->validate(['period'=>['required','date_format:Y-m']]);
        return view('payroll.email-batch', ['title'=>'Payroll', ...$batch->preview($request->user(), $data['period'])]);
    }
    public function emailBatch(Request $request, PayslipBatch $batch)
    {
        $data = $request->validate(['token'=>['required','string','max:100000'], 'confirmed'=>['required','accepted']]);
        $count = $batch->queue($request->user(), $data['token']);
        return redirect()->route('payroll.index', ['period'=>'all','status'=>'paid'])->with('success', $count.' payslips queued. Each employee receives a separate email. Refresh to check delivery.');
    }
    public function create(Request $request)
    {
        return view('payroll.form',['title'=>'Payroll','entry'=>null,'employees'=>Employee::where('is_active',true)->orderBy('full_name')->get()]);
    }
    private function lines(): array
    {
        return ['lines'=>['required','array','min:1','max:40'], 'lines.*'=>['array:kind,label,amount'],
            'lines.*.kind'=>['required',Rule::in(['income','deduction'])], 'lines.*.label'=>['required','string','max:100','regex:/^[^\x00-\x1F\x7F]+$/u'],
            'lines.*.amount'=>['required','integer','min:1','max:999999999']];
    }
    public function store(Request $request, PayrollManager $manager)
    {
        $data = $request->validate([...$this->lines(),'employee_id'=>['required','integer','exists:employees,id'],'period'=>['required','date_format:Y-m']]);
        try { $entry = $manager->create($request->user(),$data); }
        catch (\Illuminate\Database\UniqueConstraintViolationException) { PayrollManager::reject('Payroll already exists for this employee and month.'); }
        return redirect()->route('payroll.show',$entry)->with('success','Draft saved.');
    }
    public function show(Request $request, PayrollEntry $payroll, PayrollManager $manager)
    {
        abort_unless($manager->canView($request->user(),$payroll),404);
        $payroll->load('events.actor');
        return view('payroll.show',['title'=>'Payroll','entry'=>$payroll,'p'=>$payroll->payload,
            'manager'=>in_array($request->user()->role,['hr_admin','executive'],true) || !\App\Domain\Workflows\WorkflowAccess::own($request->user(),$payroll->employee_id),
            'canDecide'=>$manager->canDecide($request->user(),$payroll)]);
    }
    public function edit(PayrollEntry $payroll)
    {
        abort_unless($payroll->status === 'draft',409);
        return view('payroll.form',['title'=>'Payroll','entry'=>$payroll,'employees'=>collect()]);
    }
    public function update(Request $request, PayrollEntry $payroll, PayrollManager $manager)
    {
        $data = $request->validate([...$this->lines(),'version'=>['required','integer','min:1']]);
        $manager->edit($request->user(),$payroll,$data);
        return redirect()->route('payroll.show',$payroll)->with('success','Draft updated.');
    }
    public function transition(Request $request, PayrollEntry $payroll, PayrollManager $manager)
    {
        $data = $request->validate(['version'=>['required','integer','min:1'], 'action'=>['required',Rule::in(['submit','approve','return','paid','withdraw','void','reopen'])],
            'note'=>['nullable','required_if:action,return,void','string','max:1000'],
            'payment_date'=>['nullable','required_if:action,paid','date_format:Y-m-d','before_or_equal:'.now('Asia/Jakarta')->toDateString()],
            'payment_reference'=>['nullable','required_if:action,paid','string','max:150'],
            'payment_confirmed'=>['accepted_if:action,paid']]);
        $manager->transition($request->user(),$payroll,$data);
        return redirect()->route('payroll.show',$payroll)->with('success','Payroll updated.');
    }
    public function download(Request $request, PayrollEntry $payroll, PayrollManager $manager, PayslipPdf $pdf)
    {
        abort_unless($manager->canView($request->user(),$payroll) && $payroll->status === 'paid',404);
        try { $bytes = $pdf->generate($payroll); }
        catch (\Throwable) { PayrollManager::reject('Protected PDF unavailable. Please contact HR.'); }
        return response($bytes,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.$payroll->reference.'.pdf"']);
    }
    public function email(Request $request, PayrollEntry $payroll, PayslipDelivery $delivery)
    {
        $data = $request->validate(['version'=>['required','integer','min:1'],'retry_confirmed'=>['sometimes','accepted'],'note'=>['nullable','string','max:1000']]);
        $delivery->send($request->user(),$payroll,$data);
        return back()->with('success','Payslip accepted by SMTP.');
    }
    public function confirmEmail(Request $request, PayrollEntry $payroll, PayslipDelivery $delivery)
    {
        $data = $request->validate(['version'=>['required','integer','min:1'],'note'=>['required','string','max:1000']]);
        $delivery->confirm($request->user(),$payroll,$data);
        return back()->with('success','Email delivery reconciled.');
    }
}
