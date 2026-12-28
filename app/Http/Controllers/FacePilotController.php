<?php

namespace App\Http\Controllers;

use App\Domain\Attendance\FacePilot;
use App\Models\Employee;
use App\Models\MasterAuditLog;
use App\Models\ShiftAssignment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FacePilotController extends Controller
{
    public function manage(Request $request, Employee $employee)
    {
        $action = $request->validate(['action'=>'required|in:authorize,revoke'])['action'];
        abort_unless(config('attendance.face_pilot') || $action === 'revoke', 404);
        DB::transaction(function () use ($employee, $action, $request) {
            $person = Employee::lockForUpdate()->findOrFail($employee->id);
            $profiles = DB::table('employee_face_profiles');
            if ($action === 'authorize') {
                abort_unless($person->is_active && $person->user?->is_active && $person->user_id !== $request->user()->id
                    && in_array($person->user->role, ['employee','team_lead'], true), 403);
                $profiles->whereNull('enrolled_at')->where('authorized_until','<=',now())->delete();
                if (DB::table('employee_face_profiles')->exists()) {
                    throw ValidationException::withMessages(['face'=>'End the existing pilot before authorizing another person.']);
                }
                DB::table('employee_face_profiles')->insert([
                    'employee_id'=>$person->id, 'user_id'=>$person->user_id, 'authorized_by'=>$request->user()->id,
                    'authorized_until'=>now()->addMinutes(15), 'created_at'=>now(), 'updated_at'=>now(),
                ]);
            } else {
                $profiles->where('employee_id',$person->id)->delete();
            }
            MasterAuditLog::create(['entity'=>'employees','record_id'=>$person->id,'actor_id'=>$request->user()->id,
                'action'=>'face_'.$action, 'details'=>['pilot'=>true]]);
        });
        return back()->with('success', $action === 'authorize' ? 'Face registration open for 15 minutes.' : 'Template removed. Photo attendance restored.');
    }

    public function challenge(Request $request, FacePilot $pilot)
    {
        $d = $request->validate(['purpose'=>'required|in:enroll,in,out', 'shift_assignment_id'=>'nullable|integer']);
        $person = $request->user()->employee()->firstOrFail();
        $shift = $d['purpose'] === 'enroll' ? null : ShiftAssignment::where('employee_id',$person->id)
            ->findOrFail($d['shift_assignment_id'] ?? 0);
        return response()->json($pilot->issue($request,$person,$d['purpose'],$shift))->header('Cache-Control','no-store');
    }

    public function enroll(Request $request, FacePilot $pilot)
    {
        $request->validate(['acknowledge'=>'accepted']);
        $person = $request->user()->employee()->firstOrFail();
        abort_unless(($profile = FacePilot::profile($person)) && !$profile->enrolled_at, 403);
        $pilot->verify($request, $person, 'enroll', null);
        return response()->json(['registered'=>true])->header('Cache-Control','no-store');
    }
}
