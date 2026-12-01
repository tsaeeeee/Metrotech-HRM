<?php

namespace App\Http\Controllers;

use App\Models\Worksite;
use App\Support\MasterAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorksiteController extends Controller
{
    public function index(): View
    {
        return view('management.index', [
            'title' => 'Worksites',
            'kind' => 'worksite',
            'records' => Worksite::query()->orderBy('name')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('management.form', [
            'title' => 'Add Worksite',
            'kind' => 'worksite',
            'record' => new Worksite([
                'is_active' => true,
                'geofence_radius_m' => config('company_policy.enabled') ? 30 : 150,
                'max_accuracy_m' => 100,
                'timezone' => 'Asia/Jakarta',
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data): void {
            $model = Worksite::query()->create($data);
            MasterAudit::record($model, 'created');
        });

        return redirect()->route('worksites.index')->with('success', 'Worksite added.');
    }

    public function edit(Worksite $worksite): View
    {
        return view('management.form', [
            'title' => 'Edit Worksite',
            'kind' => 'worksite',
            'record' => $worksite,
        ]);
    }

    public function update(Request $request, Worksite $worksite): RedirectResponse
    {
        $data = $this->validated($request, $worksite);

        DB::transaction(function () use ($data, $worksite): void {
            $before = $worksite->getAttributes();
            $worksite->update($data);
            MasterAudit::record($worksite, 'updated', $before);
        });

        return redirect()->route('worksites.index')->with('success', 'Worksite updated.');
    }

    private function validated(Request $request, ?Worksite $worksite = null): array
    {
        return $request->validate([
            'code' => [
                'required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('worksites', 'code')->ignore($worksite?->id),
            ],
            'name' => ['required', 'string', 'min:2', 'max:140'],
            'address' => ['nullable', 'string', 'max:300'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'geofence_radius_m' => ['required', 'integer', config('company_policy.enabled') ? 'between:1,30' : 'between:50,1000'],
            'max_accuracy_m' => ['required', 'integer', 'between:10,500'],
            'timezone' => ['required', Rule::in(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'])],
            'is_active' => ['required', 'boolean'],
        ]);
    }
}
