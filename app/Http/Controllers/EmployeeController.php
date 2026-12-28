<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Position;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Support\EmployeeProfile;
use App\Support\MasterAudit;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $teamFilter = $request->integer('team');

        $query = Employee::query()->with(['position.department', 'position.division', 'currentMembership.team']);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('full_name', 'like', '%'.$search.'%')
                  ->orWhere('employee_number', 'like', '%'.$search.'%')
                  ->orWhere('work_email', 'like', '%'.$search.'%');
            });
        }

        if ($teamFilter > 0) {
            $query->whereHas('currentMembership', fn ($q) => $q->where('team_id', $teamFilter));
        }

        return view('people.employees.index', [
            'title' => 'Employees',
            'employees' => $query->orderBy('full_name')->paginate(20)->withQueryString(),
            'teams' => Team::query()->orderBy('name')->get(),
            'search' => $search,
            'teamFilter' => $teamFilter,
        ]);
    }

    public function create(): View
    {
        return $this->formView(new Employee(['is_active' => true]), 'Add Employee');
    }

    public function edit(Employee $employee): Response
    {
        return response($this->formView($employee->load('currentMembership'), 'Edit Employee'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $teamId = $data['team_id'] ?? null;
        unset($data['team_id']);

        DB::transaction(function () use ($data, $teamId): void {
            $employee = Employee::query()->create($data);
            MasterAudit::record($employee, 'created');
            $this->setTeam($employee, $teamId);
            app(\App\Domain\Access\ActivationInvitations::class)->provision($employee);
        });

        return redirect()->route('employees.index')->with('success', 'Employee added. Active employees receive an activation email through the notification queue. Check User Access for delivery status.');
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $data = $this->validated($request, $employee);
        $teamId = $data['team_id'] ?? null;
        unset($data['team_id']);

        $result = DB::transaction(function () use ($employee, $data, $teamId): string {
            $locked = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $prospective = (clone $locked)->fill(array_intersect_key($data, [
                'employment_started_on' => true, 'joining_year' => true,
            ]));
            \App\Domain\Workflows\AllowanceManager::guardEmploymentDate($locked, $prospective->annualLeaveStart());
            $before = $locked->getAttributes();
            $login = $locked->user()->lockForUpdate()->first();
            if ($login) {
                if ($login->email !== $data['work_email']
                    && \App\Models\User::query()->where('email', $data['work_email'])->where('id', '!=', $login->id)->exists()) {
                    throw ValidationException::withMessages(['work_email' => 'Email is already assigned to another login account.']);
                }
                $login->name = $data['full_name'];
                $login->email = $data['work_email'];
                if (!$data['is_active']) {
                    $login->is_active = false;
                }
                $emailChanged = $login->isDirty('email');
                $login->save();
                if ($emailChanged && !$login->is_active && $data['is_active']
                    && $login->activationInvitation()->whereNull('used_at')->exists()) {
                    app(\App\Domain\Access\ActivationInvitations::class)->issue($login);
                }
                if (!$login->is_active) {
                    DB::table('sessions')->where('user_id', $login->id)->delete();
                }
            }
            $locked->update($data);
            if (!$login && !$locked->activation_deferred) app(\App\Domain\Access\ActivationInvitations::class)->provision($locked);
            MasterAudit::record($locked, 'updated', $before);
            $previous = $locked->currentMembership()->value('team_id');
            $this->setTeam($locked, $teamId);
            if ($previous && $teamId && $previous != $teamId && $locked->is_active) {
                return app(\App\Domain\Scheduling\RosterChanges::class)->sync($locked, (int) $teamId, auth()->id(), $previous);
            }
            return '';
        });

        return redirect()->route('employees.index')->with('success', trim('Employee profile updated. '.$result));
    }

    private function formView(Employee $employee, string $title): View
    {
        return view('people.employees.form', [
            'title' => $title,
            'employee' => $employee,
            'positions' => Position::query()
                ->with(['department.division','division'])->where('is_active', true)->whereHas('division',fn ($q) => $q->where('is_active',true))
                ->whereHas('department', fn ($q) => $q->where('is_active', true))
                ->when($employee->position_id, fn ($q) => $q->orWhere('id', $employee->position_id))
                ->get()->sortBy(fn ($p) => $p->division?->name.' '.$p->department?->name.' '.$p->name),
            'teams' => Team::query()
                ->where('is_active', true)
                ->when($employee->exists, function ($q) use ($employee): void {
                    $existingId = $employee->currentMembership?->team_id;
                    if ($existingId) {
                        $q->orWhere('id', $existingId);
                    }
                })->orderBy('name')->get(),
        ]);
    }

    private function validated(Request $request, ?Employee $employee = null): array
    {
        $request->merge([
            'employee_number' => strtoupper(trim((string) $request->input('employee_number'))),
            'work_email' => strtolower(trim((string) $request->input('work_email'))),
        ]);

        $data = $request->validate([
            ...EmployeeProfile::rules(),
            'remove_ktp' => ['sometimes', 'boolean'],
            'employee_number' => [
                'required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('employees', 'employee_number')->ignore($employee?->id),
            ],
            'full_name' => ['required', 'string', 'min:2', 'max:120'],
            'work_email' => [
                'required', 'email', 'max:255',
                Rule::unique('employees', 'work_email')->ignore($employee?->id),
            ],
            'position_id' => ['required', 'integer', Rule::exists('positions', 'id')],
            'team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')],
            'is_active' => ['required', 'boolean'],
            'employment_started_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Jakarta')->toDateString()],
        ], [
            'ktp_number.regex' => 'Enter exactly 16 digits for the KTP number.',
            'phone_number.regex' => 'Enter 8–15 phone digits, optionally starting with +.',
            'emergency_phone.regex' => 'Enter 8–15 emergency phone digits, optionally starting with +.',
        ]);

        if ($request->boolean('remove_ktp')) {
            if (isset($data['ktp_number'])) {
                throw ValidationException::withMessages(['ktp_number' => 'Choose either replace or remove KTP.']);
            }
            $data['ktp_number'] = null;
        } elseif (!isset($data['ktp_number'])) {
            unset($data['ktp_number']); // Blank means keep the masked number.
        }
        unset($data['remove_ktp']);

        $date = array_key_exists('employment_started_on', $data)
            ? $data['employment_started_on'] : $employee?->employment_started_on?->toDateString();
        if ($date) {
            if (isset($data['joining_year']) && (int) $data['joining_year'] !== (int) substr($date, 0, 4)) {
                throw ValidationException::withMessages(['joining_year' => 'Use the year of the start date or leave the year blank.']);
            }
            $data['joining_year'] = null; // The exact date already records the year.
        }

        $position = Position::query()->with(['department','division'])->findOrFail($data['position_id']);
        $samePosition = $employee && (int) $employee->position_id === (int) $position->id;

        if ((!$position->is_active || !$position->division?->is_active || !$position->department?->is_active) && !$samePosition) {
            throw ValidationException::withMessages([
                'position_id' => 'Select an active position under an active division and department.',
            ]);
        }

        if (isset($data['team_id'])) {
            $team = Team::query()->findOrFail($data['team_id']);
            $sameTeam = $employee && (int) $employee->currentMembership?->team_id === (int) $team->id;
            if (!$team->is_active && !$sameTeam) {
                throw ValidationException::withMessages(['team_id' => 'Select an active team.']);
            }
        }

        return $data;
    }

    private function setTeam(Employee $employee, ?int $teamId): void
    {
        $current = $employee->currentMembership()->first();

        if ((int) ($current?->team_id ?? 0) === (int) ($teamId ?? 0)) {
            return;
        }

        $now = now();
        if ($current) {
            $before = $current->getAttributes();
            $current->update(['ended_at' => $now]);
            MasterAudit::record($current, 'updated', $before);
        }

        if ($teamId !== null) {
            $newMembership = TeamMembership::query()->create([
                'employee_id' => $employee->id,
                'team_id' => $teamId,
                'started_at' => $now,
            ]);
            MasterAudit::record($newMembership, 'created');
        }
    }
}
