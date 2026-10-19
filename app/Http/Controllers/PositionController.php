<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Position;
use App\Support\MasterAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PositionController extends Controller
{
    public function index(): View
    {
        return view('management.index', [
            'title' => 'Positions',
            'kind' => 'position',
            'records' => Position::query()->with('department')->orderBy('name')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('management.form', [
            'title' => 'Add Position',
            'kind' => 'position',
            'record' => new Position(['is_active' => true]),
            'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data): void {
            $model = Position::query()->create($data);
            MasterAudit::record($model, 'created');
        });

        return redirect()->route('positions.index')->with('success', 'Position added.');
    }

    public function edit(Position $position): View
    {
        return view('management.form', [
            'title' => 'Edit Position',
            'kind' => 'position',
            'record' => $position,
            'departments' => Department::query()
                ->where('is_active', true)
                ->orWhere('id', $position->department_id)
                ->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Position $position): RedirectResponse
    {
        $data = $this->validated($request, $position);

        DB::transaction(function () use ($position, $data): void {
            $before = $position->getAttributes();
            $position->update($data);
            MasterAudit::record($position, 'updated', $before);
        });

        return redirect()->route('positions.index')->with('success', 'Position updated.');
    }

    private function validated(Request $request, ?Position $position = null): array
    {
        $deptRule = Rule::exists('departments', 'id')->where(function ($query) use ($position): void {
            $query->where('is_active', true);
            if ($position) {
                $query->orWhere('id', $position->department_id);
            }
        });

        return $request->validate([
            'department_id' => ['required', 'integer', $deptRule],
            'name' => [
                'required', 'string', 'min:2', 'max:120',
                Rule::unique('positions', 'name')
                    ->where('department_id', $request->input('department_id'))
                    ->ignore($position?->id),
            ],
            'is_active' => ['required', 'boolean'],
        ]);
    }
}
