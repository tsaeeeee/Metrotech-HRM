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
            'records' => Position::query()->with(['department','division'])->orderBy('name')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('management.form', [
            'title' => 'Add Position',
            'kind' => 'position',
            'record' => new Position(['is_active' => true]),
            'departments' => Department::with('division')->where('is_active',true)->whereHas('division',fn ($q) => $q->where('is_active',true))->orderBy('name')->get(),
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
            'departments' => Department::with('division')->where(fn ($q) => $q->where('is_active',true)->whereHas('division',fn ($d) => $d->where('is_active',true)))
                ->orWhere('id',$position->department_id)->orderBy('name')->get(),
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

    public function destroy(Position $position): RedirectResponse
    {
        DB::transaction(function () use ($position) {
            $record=Position::lockForUpdate()->findOrFail($position->id);
            if ($record->employees()->exists()) throw \Illuminate\Validation\ValidationException::withMessages([
                'delete'=>'This position is assigned to employees. Move them first, or mark the position inactive.'
            ]);
            MasterAudit::record($record,'deleted',$record->getAttributes()); $record->delete();
        });
        return to_route('positions.index')->with('success','Position deleted.');
    }

    private function validated(Request $request, ?Position $position = null): array
    {
        $data=$request->validate([
            'department_id'=>['required','integer',Rule::exists('departments','id')],
            'name'=>['required','string','min:2','max:120',Rule::unique('positions','name')
                ->where('department_id',$request->input('department_id'))->ignore($position?->id)],
            'is_active'=>['required','boolean'],
        ]);
        $department=Department::with('division')->findOrFail($data['department_id']);
        if ((!$department->is_active || !$department->division?->is_active) && (int)$position?->department_id !== $department->id) {
            throw \Illuminate\Validation\ValidationException::withMessages(['department_id'=>'Select an active department under an active division.']);
        }
        return [...$data,'division_id'=>$department->division_id];
    }
}
