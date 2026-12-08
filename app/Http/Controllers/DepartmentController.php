<?php

namespace App\Http\Controllers;

use App\Models\{Department, Division};
use App\Support\MasterAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(): View
    {
        return view('management.index', [
            'title' => 'Departments',
            'kind' => 'department',
            'records' => Department::query()->with('division')->orderBy('name')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('management.form', [
            'title' => 'Add Department',
            'kind' => 'department',
            'record' => new Department(['is_active' => true]),
            'divisions' => Division::where('is_active',true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data): void {
            $model = Department::query()->create($data);
            MasterAudit::record($model, 'created');
        });

        return redirect()->route('departments.index')->with('success', 'Department added.');
    }

    public function edit(Department $department): View
    {
        return view('management.form', [
            'title' => 'Edit Department',
            'kind' => 'department',
            'record' => $department,
            'divisions' => Division::where('is_active',true)->orWhere('id',$department->division_id)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $data = $this->validated($request, $department);

        DB::transaction(function () use ($data, $department): void {
            $before = $department->getAttributes();
            $department->update($data);
            if ((int)$before['division_id'] !== (int)$department->division_id) {
                // Moving a department must not leave its positions linked to
                // the prior top-level division.
                DB::table('positions')->where('department_id',$department->id)
                    ->update(['division_id'=>$department->division_id,'updated_at'=>now()]);
            }
            MasterAudit::record($department, 'updated', $before);
        });

        return redirect()->route('departments.index')->with('success', 'Department updated.');
    }

    public function destroy(Department $department): RedirectResponse
    {
        DB::transaction(function () use ($department) {
            $record=Department::lockForUpdate()->findOrFail($department->id);
            if ($record->positions()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['delete'=>'This department still has positions. Move them first, or mark it inactive.']);
            }
            MasterAudit::record($record,'deleted',$record->getAttributes()); $record->delete();
        });
        return to_route('departments.index')->with('success','Department deleted.');
    }

    private function validated(Request $request, ?Department $department = null): array
    {
        return $request->validate([
            'division_id' => ['required','integer',Rule::exists('divisions','id')],
            'code' => [
                'required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('departments', 'code')->ignore($department?->id),
            ],
            'name' => [
                'required', 'string', 'min:2', 'max:120',
                Rule::unique('departments', 'name')->ignore($department?->id),
            ],
            'is_active' => ['required', 'boolean'],
        ]);
    }
}
