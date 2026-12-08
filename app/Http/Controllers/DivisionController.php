<?php

namespace App\Http\Controllers;

use App\Models\Division;
use App\Support\MasterAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule, ValidationException};

class DivisionController extends Controller
{
    public function index()
    {
        return view('management.index', ['title'=>'Divisions','kind'=>'division',
            'records'=>Division::withCount('departments')->orderBy('name')->paginate(20)]);
    }
    private function form(Division $record)
    {
        return view('management.form', ['title'=>($record->exists ? 'Edit' : 'Add').' Division','kind'=>'division','record'=>$record,
            'departments'=>collect()]);
    }
    public function create() { return $this->form(new Division(['is_active'=>true])); }
    public function edit(Division $division) { return $this->form($division); }
    public function store(Request $request) { return $this->save($request,new Division); }
    public function update(Request $request, Division $division) { return $this->save($request,$division); }
    private function save(Request $request, Division $division)
    {
        $data=$request->validate([
            'name'=>['required','string','min:2','max:120',Rule::unique('divisions','name')->ignore($division->id)],
            'is_active'=>['required','boolean'],
        ]);
        DB::transaction(function () use ($division,$data) {
            $record=$division->exists ? Division::lockForUpdate()->findOrFail($division->id) : $division;
            $before=$record->getAttributes(); $action=$record->exists ? 'updated' : 'created';
            $record->fill($data)->save(); MasterAudit::record($record,$action,$before);
        });
        return to_route('divisions.index')->with('success','Division saved.');
    }
    public function destroy(Division $division)
    {
        DB::transaction(function () use ($division) {
            $record=Division::lockForUpdate()->findOrFail($division->id);
            if ($record->departments()->exists() || $record->positions()->exists()) throw ValidationException::withMessages(['delete'=>'This division still has departments or positions. Move them first, or mark the division inactive.']);
            MasterAudit::record($record,'deleted',$record->getAttributes()); $record->delete();
        });
        return to_route('divisions.index')->with('success','Division deleted.');
    }
}
