<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Support\MasterAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TeamController extends Controller
{
    public function index(): View
    {
        return view('people.teams.index', [
            'title' => 'Teams',
            'teams' => Team::query()->withCount('activeMemberships')->orderBy('name')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('people.teams.form', [
            'candidates' => $this->groupLeaderCandidates(),
            'title' => 'Add Team',
            'team' => new Team(['is_active' => true]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data): void {
            $team = Team::query()->create($data);
            MasterAudit::record($team, 'created');
        });

        return redirect()->route('teams.index')->with('success', 'Team added.');
    }

    public function edit(Team $team): View
    {
        return view('people.teams.form', [
            'candidates' => $this->groupLeaderCandidates(),
            'title' => 'Edit Team',
            'team' => $team,
        ]);
    }

    public function update(Request $request, Team $team): RedirectResponse
    {
        $data = $this->validated($request, $team);

        if ($data['policy_type'] !== $team->policy_type && $team->memberships()->exists()) {
            throw ValidationException::withMessages([
                'policy_type' => 'The attendance policy cannot change after employees have been assigned. Create another team instead.',
            ]);
        }

        DB::transaction(function () use ($team, $data): void {
            $before = $team->getAttributes();
            $team->update($data);
            MasterAudit::record($team, 'updated', $before);
        });

        return redirect()->route('teams.index')->with('success', 'Team updated.');
    }

    private function groupLeaderCandidates()
    {
        return \App\Models\User::query()->where('is_active', true)->where('role','!=','executive')
            ->whereDoesntHave('employee', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')->get(['id','name','email']);
    }

    private function validated(Request $request, ?Team $team = null): array
    {
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code'))),
        ]);

        return $request->validate([
            'code' => [
                'required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('teams', 'code')->ignore($team?->id),
            ],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'group_leader_id' => ['sometimes', 'nullable', 'integer', Rule::in($this->groupLeaderCandidates()->pluck('id')->all())],
            'policy_type' => ['required', Rule::in([Team::POLICY_MS, Team::POLICY_MOBILE])],
            'is_active' => ['required', 'boolean'],
        ]);
    }
}
