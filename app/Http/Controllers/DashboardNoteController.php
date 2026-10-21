<?php

namespace App\Http\Controllers;

use App\Models\DashboardNote;
use App\Models\MasterAuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardNoteController extends Controller
{
    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'note_date' => ['required','date_format:Y-m-d'],
            'content' => ['nullable','string','max:200'],
            'range' => ['nullable','in:today,week,month'],
        ]);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['note_date']);
        $body = trim($data['content'] ?? '');

        DB::transaction(function () use ($date, $body, $request): void {
            $existing = DashboardNote::query()->whereDate('note_date', $date->toDateString())
                ->lockForUpdate()->first();
            if ($body === '') {
                if ($existing) {
                    $id = $existing->id;
                    $existing->delete();
                    $this->audit($request, $id, 'deleted', $date->toDateString());
                }
            } else {
                if ($existing) {
                    $existing->update(['content' => $body,'updated_by' => $request->user()->id]);
                    $this->audit($request, $existing->id, 'updated', $date->toDateString());
                } else {
                    $note = DashboardNote::query()->create([
                        'note_date' => $date->toDateString(),'content' => $body,
                        'updated_by' => $request->user()->id,
                    ]);
                    $this->audit($request, $note->id, 'created', $date->toDateString());
                }
            }
        });

        return redirect()->route('dashboard.hr', [
            'month' => $date->format('Y-m'), 'day' => $date->toDateString(),
            'range' => $data['range'] ?? 'week',
        ])->with('success', $body === '' ? 'Calendar note cleared.' : 'Calendar note saved.');
    }

    private function audit(Request $request, int $id, string $action, string $date): void
    {
        // Audit the mutation without duplicating free-text notes or other sensitive data.
        MasterAuditLog::query()->create([
            'actor_id' => $request->user()->id, 'entity' => 'dashboard_notes',
            'record_id' => $id,'action' => $action,
            'details' => ['date' => $date],
        ]);
    }
}
