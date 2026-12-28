<?php
namespace App\Http\Controllers;

use App\Models\{AttendanceCase,AttendanceSession,LeaveRequest};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class PolicyReportController extends Controller
{
    public function __invoke(Request $request)
    {
        abort_unless(config('company_policy.enabled') && ($request->user()->hasRole('executive') || $request->user()->hasRole('hr_admin')),403);
        $month=$request->validate(['month'=>['nullable','date_format:Y-m']])['month'] ?? now('Asia/Jakarta')->format('Y-m');
        $start=$month.'-01'; $end=CarbonImmutable::parse($start)->endOfMonth()->toDateString();
        $sessions=AttendanceSession::clockedBetween($start, $end)
            ->selectRaw('employee_id,COUNT(DISTINCT '.AttendanceSession::LOCAL_DAY.') AS present_days,COUNT(*) AS sessions,SUM(CASE WHEN late_seconds > 0 THEN 1 ELSE 0 END) AS late,
                SUM(CASE WHEN effective_minutes IS NOT NULL THEN effective_minutes ELSE 0 END) AS effective,
                SUM(CASE WHEN effective_minutes IS NULL THEN 1 ELSE 0 END) AS unmeasured')->toBase()->groupBy('employee_id')->get()->keyBy('employee_id');
        $leaves=LeaveRequest::where('status','approved')->whereDate('date_from','<=',$end)->whereDate('date_to','>=',$start)
            ->get(['employee_id','type','annual_work_dates'])->groupBy('employee_id');
        $cases=AttendanceCase::with('activities')->whereDate('work_date','>=',$start)->whereDate('work_date','<=',$end)->get()->groupBy('employee_id');
        $people=\App\Models\Employee::whereIn('id',$sessions->keys()->merge($leaves->keys())->merge($cases->keys())->unique())
            ->orderBy('full_name')->paginate(50)->withQueryString();
        return view('attendance.policy-report',compact('month','sessions','leaves','cases','people','start','end')+['title'=>'Monthly operations report']);
    }
}
