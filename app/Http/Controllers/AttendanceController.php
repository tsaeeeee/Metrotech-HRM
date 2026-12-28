<?php

namespace App\Http\Controllers;

use App\Domain\Attendance\AttendanceEvidence;
use App\Domain\Attendance\FacePilot;
use App\Domain\Attendance\AttendanceRecorder;
use App\Models\AttendanceCase;
use App\Models\AttendancePunch;
use App\Models\AttendanceSession;
use App\Models\ShiftAssignment;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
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
        $memberTeam = $employee?->currentMembership()->with('team')->first()?->team;
        // Keep older shifts visible for checkout corrections even after a transfer.
        $openSessions = $employee
            ? AttendanceSession::query()->with(['punches', 'assignment.shiftTemplate', 'requests'])
                ->where('employee_id', $employee->id)
                ->where('status', AttendanceSession::OPEN)->get()
            : collect();
        $openShiftIds = $openSessions->pluck('shift_assignment_id');
        // Never let the eight-item nearby roster cap hide an unfinished
        // session. Prioritize open shifts, then append upcoming/recent ones.
        $shifts = collect();
        if ($employee) {
            $shiftQuery = ShiftAssignment::query()
                ->with(['team:id,name', 'shiftTemplate:id,code,name', 'worksite'])
                ->where('employee_id', $employee->id)
                ->where('status', ShiftAssignment::SCHEDULED);

            $openShifts = $openShiftIds->isEmpty()
                ? collect()
                : (clone $shiftQuery)->whereIn('id', $openShiftIds)
                    ->orderBy('starts_at_utc')->get();
            $nearbyShifts = (clone $shiftQuery)
                ->where('starts_at_utc', '<=', $now->addDay())
                ->where('ends_at_utc', '>=', $now->subDay())
                ->orderBy('starts_at_utc')->limit(8)->get();
            $shifts = $openShifts->concat($nearbyShifts)->unique('id')->values();
        }
        $recentSessions = $employee
            ? AttendanceSession::query()->with(['punches', 'assignment.shiftTemplate', 'requests'])
                ->where('employee_id', $employee->id)
                ->latest('clock_in_at_utc')->limit(12)->get()
            : collect();
        $sessions = $recentSessions->concat($openSessions)->unique('id')->sortByDesc('clock_in_at_utc')->values();
        $week = $now->timezone('Asia/Jakarta')->startOfWeek(CarbonImmutable::MONDAY);
        $weekly = AttendanceSession::where('employee_id', $employee?->id ?? 0)
            ->clockedBetween($week->toDateString(), $week->addDays(6)->toDateString());
        $weeklyCount = $weekly->count();
        $weeklyDays = (clone $weekly)->dayCount();
        $sessionByShift = $sessions->keyBy('shift_assignment_id');

        $pendingRoster = $employee ? AttendanceCase::where('employee_id', $employee->id)
            ->where('kind', 'schedule')->whereIn('status', ['pending','reviewed'])
            ->get(['work_date'])->keyBy(fn ($case) => $case->work_date->toDateString()) : collect();
        $pendingCheckins = $shifts->isEmpty() ? collect() : AttendanceCase::where('employee_id', $employee->id)
            ->whereIn('shift_assignment_id', $shifts->pluck('id'))->where('kind', 'missing_in')
            ->whereIn('status', ['pending','reviewed'])->pluck('id', 'shift_assignment_id');

        return view('attendance.index', compact('weeklyDays','pendingRoster','weeklyCount','employee','shifts','sessions','sessionByShift','now','memberTeam','pendingCheckins'))
            ->with('title', 'My Attendance');
    }

    /**
     * Dedicated full-viewport punch screen, restricted to the signed-in Employee.
     */
    public function capture(Request $request, ShiftAssignment $shiftAssignment): View|RedirectResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(['in', 'out'])]]);
        $employee = $request->user()->employee()->firstOrFail();
        abort_unless($employee->is_active
            && (int) $shiftAssignment->employee_id === (int) $employee->id
            && $shiftAssignment->status === ShiftAssignment::SCHEDULED, 403);

        $memberTeam = $employee->currentMembership()->with('team')->first()?->team;
        abort_unless($memberTeam?->is_active, 403);

        $session = AttendanceSession::query()
            ->where('shift_assignment_id', $shiftAssignment->id)->first();
        $now = CarbonImmutable::now('UTC');

        // An old capture link can outlive a transfer or the eight-hour window.
        // Only the owner of an open session may be sent to its correction form.
        if ($data['type'] === 'out' && $session?->status === AttendanceSession::OPEN) {
            abort_unless((int) $session->employee_id === (int) $employee->id, 403);
            if ($shiftAssignment->requiresCheckoutRequest($memberTeam, $now)) {
                return to_route('attendance.cases', ['checkout' => $session->id]);
            }
        }

        if ($data['type'] === 'in' && !$session) {
            if ($now->gt($shiftAssignment->clockInDeadline())) {
                return to_route('attendance.cases', ['checkin' => $shiftAssignment->id]);
            }
            if (!$shiftAssignment->matchesActiveTeam($memberTeam)) {
                return to_route('attendance.index')->withErrors([
                    'shift' => 'Your shift does not match your current team. Ask HR to save this shift again for your current team.',
                ]);
            }
        }
        abort_unless($shiftAssignment->matchesActiveTeam($memberTeam), 403);
        $canIn = $data['type'] === 'in'
            && !$session
            && $now->greaterThanOrEqualTo($shiftAssignment->starts_at_utc->subHour())
            && $now->lessThanOrEqualTo($shiftAssignment->clockInDeadline());
        $canOut = $data['type'] === 'out'
            && $session?->status === AttendanceSession::OPEN;
        abort_unless($canIn || $canOut, 403, 'No active punch window is available for this shift.');

        $shiftAssignment->load(['shiftTemplate', 'worksite', 'team']);
        return view('attendance.capture', [
            'shift' => $shiftAssignment,
            'punchType' => $data['type'],
            'faceMode' => FacePilot::active($employee),
            'employee' => $employee,
            'title' => $data['type'] === 'in' ? 'Clock In' : 'Clock Out',
        ]);
    }

    public function punch(Request $request, AttendanceRecorder $recorder, AttendanceEvidence $evidence): RedirectResponse|JsonResponse
    {
        $person = $request->user()->employee()->firstOrFail();
        $face = FacePilot::active($person);
        $data = $request->validate([
            'shift_assignment_id' => ['required', 'integer', Rule::exists('shift_assignments', 'id')],
            'type' => ['required', Rule::in(['in', 'out'])],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['required', 'numeric', 'min:0.01', 'max:10000'],
            'position_time_ms' => ['required', 'integer', 'min:1'],
            'unpaid_break_minutes' => [config('company_policy.enabled') && $request->input('type') === 'out' ? 'required' : 'nullable','integer','between:0,1440'],
            'frames' => $face ? ['required','array'] : ['prohibited'],
            'selfie' => $face ? ['prohibited'] : ['required', 'file', 'mimes:jpeg,jpg,png', 'max:2048'],
        ]);
        $employee = $person;
        $shift = ShiftAssignment::query()->findOrFail($data['shift_assignment_id']);

        // Identity and shift ownership checked BEFORE reading/storing any uploaded image.
        abort_unless((int) $shift->employee_id === (int) $employee->id, 403);

        $proof = $face ? app(FacePilot::class)->verify($request, $employee, $data['type'], $shift) : null;
        $session = $recorder->record(
            $employee, $shift, $data['type'], $data, $data['selfie'] ?? null, $evidence, $proof
        );

        $message = $data['type'] === 'in'
            ? 'Clock In recorded at server time '.$session->clock_in_at_utc->timezone('Asia/Jakarta')->format('H:i').' WIB.'
            : 'Clock Out recorded. Status: '.str_replace('_', ' ', $session->status).'.';

        if ($request->expectsJson()) {
            $request->session()->flash('success', $message);
            return response()->json([
                'ok' => true,
                'redirect' => route('attendance.index'),
                'status' => $session->status,
            ]);
        }

        return redirect()->route('attendance.index')->with('success', $message);
    }

    public function review(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $user = $request->user();
        $role = $user->role;
        abort_unless(in_array($role, [Roles::HR_ADMIN, Roles::EXECUTIVE, Roles::TEAM_LEAD], true), 403);

        $query = AttendanceSession::query()
            ->with(['employee:id,employee_number,full_name', 'assignment.shiftTemplate', 'punches', 'requests'])
            ->latest('clock_in_at_utc')->orderByDesc('id');

        if ($role === Roles::TEAM_LEAD) {
            $teamIds = $user->leadTeams()->where('is_active', true)->pluck('teams.id')->all();
            $query->whereIn('team_id', $teamIds);
        }

        if (config('company_policy.enabled') && $role === Roles::EXECUTIVE) $query->whereIn('team_id',\App\Domain\Workflows\WorkflowAccess::groupTeams($user)->select('teams.id'));
        $filter = $request->validate(['week' => ['nullable', 'date_format:Y-m-d'], 'employee_id' => ['nullable', 'integer','min:1'], 'export'=>['nullable','in:csv']]);
        if (!empty($filter['week'])) {
            $from = CarbonImmutable::parse($filter['week'], 'Asia/Jakarta')->startOfWeek(CarbonImmutable::MONDAY);
            $query->clockedBetween($from->toDateString(), $from->addDays(6)->toDateString());
        }
        $peopleQuery = (clone $query)->reorder()->withoutEagerLoads()->select('employee_id');
        if (!empty($filter['employee_id'])) $query->where('employee_id', $filter['employee_id']);
        if (($filter['export'] ?? null) === 'csv') {
            return $this->exportRecords($query);
        }
        $people = \App\Models\Employee::whereIn('id', $peopleQuery)->orderBy('full_name')->get(['id','full_name']);

        $weekSummary = [];
        if (isset($from) && !empty($filter['employee_id']) && $people->contains('id', (int) $filter['employee_id'])) {
            $clockIns = (clone $query)->reorder()->withoutEagerLoads()->get()
                ->countBy(fn ($s) => $s->attendanceDate()->toDateString());
            $roster = ShiftAssignment::where('employee_id', $filter['employee_id'])->where('status', 'scheduled')
                ->whereDate('work_date', '>=', $from->toDateString())->whereDate('work_date', '<=', $from->addDays(6)->toDateString())
                ->when(isset($teamIds), fn ($q) => $q->whereIn('team_id', $teamIds ?? []))
                ->when(config('company_policy.enabled') && $role === Roles::EXECUTIVE,
                    fn ($q) => $q->whereIn('team_id', \App\Domain\Workflows\WorkflowAccess::groupTeams($user)->select('teams.id')))
                ->with('shiftTemplate:id,code')->get()->keyBy(fn ($s) => $s->work_date->toDateString());
            foreach (range(0,6) as $i) {
                $day = $from->addDays($i);
                $key = $day->toDateString();
                $weekSummary[] = [$day->format('D d M'), $clockIns->get($key, 0), $roster->get($key)?->shiftTemplate?->code ?? '—'];
            }
        }
        return view('attendance.review', [
            'weekSummary' => $weekSummary,
            'people' => $people,
            'presentDays' => !empty($filter['employee_id']) ? (clone $query)->dayCount() : null,
            'title' => 'Attendance Records',
            'sessions' => $query->paginate(20)->withQueryString(),
        ]);
    }

    private function exportRecords(\Illuminate\Database\Eloquent\Builder $query): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query->without('punches');
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            $write = static function (array $row) use ($out): void {
                foreach ($row as $i => $value) {
                    if (is_string($value) && preg_match('/^[\s\p{C}\p{Z}]*[=+@\-＝＋＠－]/u', $value)) {
                        $row[$i] = "'".$value;
                    }
                }
                fputcsv($out, $row, ',', '"', '', "\r\n");
            };
            $write(['Clock-in date','Employee ID','Employee','Roster date','Shift','Policy','Time zone',
                'Clock In','Clock Out','Approved In','Approved Out','Status','Recorded minutes','Unpaid break minutes','Effective minutes','Manual entry']);
            foreach ($query->lazy(250) as $session) {
                $approved = $session->requests->where('status','approved')
                    ->whereIn('kind',['missing_in','missing_out','correction'])->sortByDesc('id')->first();
                $local = fn ($date) => $date?->timezone($session->timezone)->format('Y-m-d H:i');
                $write([$session->attendanceDate()->toDateString(),$session->employee?->employee_number,
                    $session->employee?->full_name,$session->work_date->toDateString(),$session->assignment?->shiftTemplate?->code,
                    strtoupper($session->policy_type),$session->timezone,$local($session->clock_in_at_utc),
                    $local($session->clock_out_at_utc),$local($approved?->claimed_in),$local($approved?->claimed_out),
                    $session->status,$session->elapsed_minutes,$session->unpaid_break_minutes,
                    $session->effective_minutes,$session->isManualEntry() ? 'Yes' : 'No']);
            }
            fclose($out);
        }, 'attendance-'.now('Asia/Jakarta')->format('Ymd-His').'.csv',
            ['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    public function evidence(Request $request, AttendancePunch $punch): BinaryFileResponse
    {
        $session = $punch->session;
        $user = $request->user();

        $allowed = $user->employee()->whereKey($session->employee_id)->exists()
            || $user->hasRole('hr_admin') || (!config('company_policy.enabled') && $user->hasRole('executive'))
            || (config('company_policy.enabled') && \App\Domain\Workflows\WorkflowAccess::groupTeams($user)->whereKey($session->team_id)->exists())
            || ($user->role === Roles::TEAM_LEAD
                && $user->leadTeams()->whereKey($session->team_id)->where('is_active', true)->exists());

        abort_unless($allowed, 403);

        $path = $punch->evidence_private_path;
        abort_if(!$path || $path === 'expired' || !str_starts_with($path, 'attendance/')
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

