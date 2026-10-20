<?php

namespace App\Http\Controllers;

use App\Domain\Attendance\AttendanceEvidence;
use App\Domain\Attendance\AttendanceRecorder;
use App\Models\AttendancePunch;
use App\Models\AttendanceSession;
use App\Models\ShiftAssignment;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $employee = $request->user()->employee()->first();
        $now = CarbonImmutable::now('UTC');
        $shifts = $employee
            ? ShiftAssignment::query()
                ->with(['team:id,name', 'shiftTemplate:id,code,name', 'worksite'])
                ->where('employee_id', $employee->id)
                ->where('status', ShiftAssignment::SCHEDULED)
                ->where('starts_at_utc', '<=', $now->addDays(1))
                ->where('ends_at_utc', '>=', $now->subDays(1))
                ->orderBy('starts_at_utc')->limit(8)->get()
            : collect();
        $pilotAllowed = $this->pilotAllowed($request);
        $sessions = $employee
            ? AttendanceSession::query()->with(['punches', 'assignment.shiftTemplate'])
                ->where('employee_id', $employee->id)
                ->latest('id')->limit(12)->get()
            : collect();
        $sessionByShift = $sessions->keyBy('shift_assignment_id');

        return view('attendance.index', compact('employee','shifts','sessions','sessionByShift','now','pilotAllowed'))
            ->with('title', 'My Attendance');
    }

    public function punch(Request $request, AttendanceRecorder $recorder, AttendanceEvidence $evidence): RedirectResponse
    {
        abort_unless($this->pilotAllowed($request), 403, 'Attendance is enabled for approved dummy pilot accounts only.');
        $data = $request->validate([
            'shift_assignment_id' => ['required', 'integer', Rule::exists('shift_assignments', 'id')],
            'type' => ['required', Rule::in(['in', 'out'])],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['required', 'numeric', 'min:0.01', 'max:10000'],
            'position_time_ms' => ['required', 'integer', 'min:1'],
            'selfie' => ['required', 'file', 'mimes:jpeg,jpg,png', 'max:2048'],
        ]);
        $employee = $request->user()->employee()->firstOrFail();
        $shift = ShiftAssignment::query()->findOrFail($data['shift_assignment_id']);

        // Identity and shift ownership checked BEFORE reading/storing any uploaded image.
        abort_unless((int) $shift->employee_id === (int) $employee->id, 403);

        $session = $recorder->record(
            $employee, $shift, $data['type'], $data, $data['selfie'], $evidence
        );

        return redirect()->route('attendance.index')->with(
            'success', $data['type'] === 'in'
                ? 'Clock In recorded at server time '. $session->clock_in_at_utc->timezone('Asia/Jakarta')->format('H:i').' WIB.'
                : 'Clock Out recorded. Status: '.str_replace('_', ' ', $session->status).'.'
        );
    }

    public function review(Request $request): View
    {
        $user = $request->user();
        $role = $user->role;
        abort_unless(in_array($role, [Roles::HR_ADMIN, Roles::EXECUTIVE, Roles::TEAM_LEAD], true), 403);

        $query = AttendanceSession::query()
            ->with(['employee:id,employee_number,full_name', 'assignment.shiftTemplate', 'punches'])
            ->latest('id');

        if ($role === Roles::TEAM_LEAD) {
            $teamIds = $user->leadTeams()->where('is_active', true)->pluck('teams.id')->all();
            $query->whereIn('team_id', $teamIds);
        }

        return view('attendance.review', [
            'title' => 'Attendance Records',
            'sessions' => $query->paginate(20),
        ]);
    }

    private function pilotAllowed(Request $request): bool
    {
        return config('attendance.pilot_enabled') === true
            && in_array($request->user()->email, config('attendance.pilot_emails', []), true);
    }

    public function evidence(Request $request, AttendancePunch $punch): BinaryFileResponse
    {
        $session = $punch->session;
        $user = $request->user();

        $allowed = $user->employee()->whereKey($session->employee_id)->exists()
            || in_array($user->role, [Roles::HR_ADMIN, Roles::EXECUTIVE], true)
            || ($user->role === Roles::TEAM_LEAD
                && $user->leadTeams()->whereKey($session->team_id)->where('is_active', true)->exists());

        abort_unless($allowed, 403);

        $path = $punch->evidence_private_path;
        abort_if($path === 'expired' || !str_starts_with($path, 'attendance/')
            || !Storage::disk('local')->exists($path), 404);

        $response = response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'image/jpeg',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="attendance-evidence.jpg"',
        ]);
        // Symfony BinaryFileResponse defaults to public caches unless explicitly overridden.
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }
}
