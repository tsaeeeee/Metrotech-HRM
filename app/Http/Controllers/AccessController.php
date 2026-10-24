<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeAccessInvitation;
use App\Models\Team;
use App\Models\User;
use App\Support\AccessAudit;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccessController extends Controller
{
    public function index(): View
    {
        $employees = Employee::query()
            ->with(['user', 'position.department', 'currentMembership.team'])
            ->orderBy('full_name')->paginate(20);

        return view('access.index', [
            'title' => 'User Access',
            'employees' => $employees,
        ]);
    }

    public function edit(Employee $employee): Response
    {
        return response()->view('access.edit', [
            'title' => 'Employee Access',
            'employee' => $employee->load(['user.leadTeams', 'currentMembership.team', 'position.department']),
            'teams' => Team::query()->where('is_active', true)->orderBy('name')->get(),
        ])->header('Cache-Control', 'no-store, private')
          ->header('Referrer-Policy', 'no-referrer');
    }

    public function provision(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in([Roles::EMPLOYEE, Roles::TEAM_LEAD, Roles::EXECUTIVE])],
            'teams' => ['sometimes', 'array', 'max:50'],
            'teams.*' => ['integer', 'distinct', Rule::exists('teams', 'id')],
        ]);

        $link = DB::transaction(function () use ($employee, $data): string {
            $locked = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            if (!$locked->is_active || $locked->user_id) {
                throw ValidationException::withMessages(['employee' => 'Only active, unlinked employees can receive a new account.']);
            }

            if (User::query()->where('email', $locked->work_email)->exists()) {
                throw ValidationException::withMessages(['employee' => 'This email already belongs to a login account. Resolve the conflict first.']);
            }

            $user = User::query()->create([
                'name' => $locked->full_name,
                'email' => $locked->work_email,
                'password' => Str::random(80),
                'role' => $data['role'],
                'is_active' => false,
            ]);

            $locked->user_id = $user->id;
            $locked->save();

            $this->assignLeadTeams($user, $data['teams'] ?? []);
            AccessAudit::record($user, 'created');

            return $this->makeInvitation($user);
        });

        return redirect()->route('access.edit', $employee)
            ->with('success', 'Account created. Share the one-time activation URL using a secure channel.')
            ->with('activation_url', $link);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in([Roles::EMPLOYEE, Roles::TEAM_LEAD, Roles::EXECUTIVE])],
            'is_active' => ['required', 'boolean'],
            'teams' => ['sometimes', 'array'],
            'teams.*' => ['integer', 'distinct', Rule::exists('teams', 'id')],
        ]);

        DB::transaction(function () use ($employee, $data): void {
            $locked = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $user = $locked->user()->lockForUpdate()->firstOrFail();
            $old = ['role' => $user->role, 'is_active' => (bool) $user->is_active];
            $activated = EmployeeAccessInvitation::query()
                ->where('user_id', $user->id)
                ->whereNotNull('used_at')->exists();

            if ($data['is_active'] && !$locked->is_active) {
                throw ValidationException::withMessages(['is_active' => 'Activate the employee profile first.']);
            }
            if ($data['is_active'] && !$activated && EmployeeAccessInvitation::query()
                ->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['is_active' => 'Employee must first set their password using the invitation.']);
            }
            $user->fill(['role' => $data['role'], 'is_active' => (bool) $data['is_active']])->save();
            $this->assignLeadTeams($user, $data['teams'] ?? []);

            if (!$user->is_active) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            if ($user->is_active) {
                // Prevent unused setup links from later activating a disabled account.
                EmployeeAccessInvitation::query()->where('user_id', $user->id)
                    ->whereNull('used_at')->update(['used_at' => now()]);
            }
            AccessAudit::record($user, 'updated', $old);
        });

        return redirect()->route('access.edit', $employee)->with('success', 'Login permissions saved.');
    }

    public function renew(Employee $employee): RedirectResponse
    {
        $link = DB::transaction(function () use ($employee): string {
            $locked = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $user = $locked->user()->lockForUpdate()->firstOrFail();

            if (!$locked->is_active || $user->is_active) {
                throw ValidationException::withMessages(['employee' => 'Activation link can only be renewed for an inactive login on an active employee profile.']);
            }

            // A new invitation supersedes the previous secret and revokes any existing sessions.
            DB::table('sessions')->where('user_id', $user->id)->delete();
            AccessAudit::record($user, 'updated');
            return $this->makeInvitation($user);
        });

        return redirect()->route('access.edit', $employee)
            ->with('success', 'Previous invitation revoked. Share this replacement link securely.')
            ->with('activation_url', $link);
    }

    private function assignLeadTeams(User $user, array $teamIds): void
    {
        if ($user->role !== Roles::TEAM_LEAD) {
            $user->leadTeams()->sync([]);
            return;
        }

        $ids = collect($teamIds)->map(fn ($id) => (int) $id)->unique()->values()->all();
        if (Team::query()->whereIn('id', $ids)->where('is_active', false)->exists()) {
            throw ValidationException::withMessages(['teams' => 'Select active teams only.']);
        }

        $user->leadTeams()->sync($ids);
    }

    private function makeInvitation(User $user): string
    {
        $secret = bin2hex(random_bytes(32));
        EmployeeAccessInvitation::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['token_hash' => hash('sha256', $secret), 'expires_at' => now()->addHours(24), 'used_at' => null],
        );

        return route('access.activate.show', ['token' => $secret]);
    }
}
