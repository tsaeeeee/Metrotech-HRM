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
        $action = $request->validate(['action'=>'required|in:authorize,revoke,reset'])['action'];
        abort_unless(config('attendance.face_pilot') || $action === 'revoke', 404);
        DB::transaction(function () use ($employee, $action, $request) {
            $person = Employee::lockForUpdate()->findOrFail($employee->id);
            $profiles = DB::table('employee_face_profiles');
            if ($action !== 'revoke') {
                abort_unless($person->is_active && $person->user?->is_active && $person->user_id !== $request->user()->id
                    && in_array($person->user->role, ['employee','team_lead'], true), 403);
                if ($action === 'reset') {
                    abort_unless(FacePilot::trialAccount($person), 403);
                    $request->validate(['profile_id'=>'required|integer']);
                    $removed = $profiles->where('employee_id',$person->id)->where('user_id',$person->user_id)
                        ->where('id',$request->integer('profile_id'))->delete();
                    abort_unless($removed === 1, 409);
                } else {
                    $profiles->whereNull('enrolled_at')->where('authorized_until','<=',now())->delete();
                }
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
        return back()->with('success', $action !== 'revoke' ? 'Face registration open for 15 minutes.' : 'Template removed. Photo attendance restored.');
    }

    public function challenge(Request $request, FacePilot $pilot)
    {
        $d = $request->validate(['purpose'=>'required|in:enroll,in,out,trial', 'shift_assignment_id'=>'prohibited_if:purpose,trial|nullable|integer']);
        $person = $request->user()->employee()->firstOrFail();
        $shift = in_array($d['purpose'], ['enroll','trial'], true) ? null : ShiftAssignment::where('employee_id',$person->id)
            ->findOrFail($d['shift_assignment_id'] ?? 0);
        return response()->json($pilot->issue($request,$person,$d['purpose'],$shift))->header('Cache-Control','no-store');
    }

    public function trial(Request $request, FacePilot $pilot)
    {
        $person = $request->user()->employee()->firstOrFail();
        abort_unless(FacePilot::trialAccount($person) && FacePilot::active($person), 403);
        $request->validate(['shift_assignment_id'=>'prohibited', 'type'=>'prohibited']);
        $pilot->verify($request, $person, 'trial', null);

        return response()->json(['trial_passed'=>true])->header('Cache-Control','no-store');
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
