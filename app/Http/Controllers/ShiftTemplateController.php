<?php

namespace App\Http\Controllers;

use App\Domain\Scheduling\ShiftClock;
use App\Models\ShiftTemplate;
use App\Support\MasterAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class ShiftTemplateController extends Controller
{
    public function index(): View
    {
        return view('scheduling.templates.index', [
            'title' => 'Shift Roster',
            'templates' => ShiftTemplate::query()->withCount('assignments')->orderBy('name')->paginate(30),
        ]);
    }

    public function destroy(Request $request, ShiftTemplate $shiftTemplate, \App\Domain\Scheduling\RosterChanges $changes): RedirectResponse
    {
        $message = DB::transaction(fn () => $changes->retire($shiftTemplate, $request->user()->id));
        return redirect()->route('shift-templates.index')->with('success', $message);
    }

    public function create(): View
    {
        return view('scheduling.templates.form', [
            'title' => 'Add Shift Roster',
            'template' => new ShiftTemplate(['start_time' => '09:00', 'end_time' => '17:00', 'is_active' => true]),
        ]);
    }

    public function edit(ShiftTemplate $shiftTemplate): View
    {
        return view('scheduling.templates.form', [
            'title' => 'Edit Shift Roster',
            'template' => $shiftTemplate,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data): void {
            $template = ShiftTemplate::query()->create($data);
            MasterAudit::record($template, 'created');
        });

        return redirect()->route('shift-templates.index')->with('success', 'Shift roster added.');
    }

    public function update(Request $request, ShiftTemplate $shiftTemplate): RedirectResponse
    {
        $data = $this->validated($request, $shiftTemplate);

        if ($shiftTemplate->assignments()->exists() && (
            $shiftTemplate->start_time !== $data['start_time'] ||
            $shiftTemplate->end_time !== $data['end_time']
        )) {
            throw ValidationException::withMessages([
                'start_time' => 'A template already used in scheduling cannot change its hours. Create a new template instead.',
            ]);
        }

        DB::transaction(function () use ($data, $shiftTemplate): void {
            $before = $shiftTemplate->getAttributes();
            $shiftTemplate->update($data);
            MasterAudit::record($shiftTemplate, 'updated', $before);
        });

        return redirect()->route('shift-templates.index')->with('success', 'Shift roster updated.');
    }

    private function validated(Request $request, ?ShiftTemplate $shiftTemplate = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $data = $request->validate([
            'code' => [
                'required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('shift_templates', 'code')->ignore($shiftTemplate?->id),
            ],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'is_active' => ['required', 'boolean'],
        ]);

        try {
            $data['duration_minutes'] = ShiftClock::minutes($data['start_time'], $data['end_time']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['end_time' => $e->getMessage()]);
        }

        return $data;
    }
}
