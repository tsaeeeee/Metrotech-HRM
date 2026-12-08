<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Convert Department > Division > Position into Division > Department > Position.
     * Keep original division, position and employee IDs. Reuse department IDs when
     * possible; split a shared legacy department only when its divisions need
     * distinct parent relationships.
     */
    public function up(): void
    {
        Schema::table('divisions', function (Blueprint $table): void {
            $table->foreignId('department_id')->nullable()->change();
        });
        Schema::table('departments', function (Blueprint $table): void {
            $table->foreignId('division_id')->nullable()->constrained('divisions')->restrictOnDelete();
        });

        $legacyDepartments = DB::table('departments')->orderBy('id')->get();
        $legacyDivisions = DB::table('divisions')->orderBy('id')->get();
        // Move existing names to deterministic temporary labels first, so a
        // renamed "General" cannot collide with a sibling still holding that
        // name during the transition.
        foreach ($legacyDivisions as $legacyDivision) {
            DB::table('divisions')->where('id',$legacyDivision->id)
                ->update(['name'=>'__HRM_MIG_'.$legacyDivision->id]);
        }
        $usedNames = [];

        $uniqueDivisionName = function (string $name, string $suffix) use (&$usedNames): string {
            $base = trim($name) ?: 'General';
            $candidate = mb_substr($base, 0, 120);
            if (isset($usedNames[mb_strtolower($candidate)])) {
                $tail = ' ('.$suffix.')';
                $candidate = mb_substr($base, 0, 120-mb_strlen($tail)).$tail;
            }
            $counter = 1;
            while (isset($usedNames[mb_strtolower($candidate)])) {
                $tail = ' ('.$suffix.'-'.$counter++.')';
                $candidate = mb_substr($base, 0, 120-mb_strlen($tail)).$tail;
            }
            $usedNames[mb_strtolower($candidate)] = true;
            return $candidate;
        };

        foreach ($legacyDepartments as $department) {
            $divisions = $legacyDivisions->where('department_id', $department->id)->values();
            if ($divisions->isEmpty()) {
                $name = $uniqueDivisionName($department->name, (string) $department->id);
                $divisionId = DB::table('divisions')->insertGetId([
                    'department_id' => $department->id, 'name' => $name,
                    'is_active' => $department->is_active,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('departments')->where('id', $department->id)->update(['division_id' => $divisionId]);
                DB::table('positions')->where('department_id', $department->id)->whereNull('division_id')
                    ->update(['division_id' => $divisionId]);
                continue;
            }

            foreach ($divisions as $index => $division) {
                $name = $uniqueDivisionName(
                    $division->name === 'General' ? $department->name : $division->name,
                    $department->code
                );
                DB::table('divisions')->where('id', $division->id)->update(['name' => $name]);

                if ($index === 0) {
                    $newDepartmentId = $department->id;
                    DB::table('departments')->where('id', $newDepartmentId)->update(['division_id' => $division->id]);
                } else {
                    // A department formerly containing several divisions must
                    // be represented by one department per top-level division.
                    $newDepartmentId = DB::table('departments')->insertGetId([
                        'division_id' => $division->id,
                        'code' => 'MIG'.str_pad((string) $division->id, 8, '0', STR_PAD_LEFT),
                        'name' => mb_substr($department->name, 0, 95).' ('.$division->id.')',
                        'is_active' => $department->is_active,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                DB::table('positions')->where('division_id', $division->id)
                    ->update(['department_id' => $newDepartmentId]);
            }
            // Defensive backfill for manual legacy records without a division.
            DB::table('positions')->where('department_id', $department->id)->whereNull('division_id')
                ->update(['division_id' => $divisions[0]->id]);
        }

        // Legacy relationship no longer defines hierarchy; release its FK so
        // deleting an unused department is not blocked by invisible references.
        DB::table('divisions')->whereNotNull('department_id')->update(['department_id' => null]);

        if (DB::table('departments')->whereNull('division_id')->exists()) {
            throw new RuntimeException('Organization hierarchy conversion left unassigned departments.');
        }
        if (DB::table('positions')->whereNull('division_id')->exists()) {
            throw new RuntimeException('Organization hierarchy conversion left unassigned positions.');
        }
        $inconsistent = DB::table('positions as p')
            ->leftJoin('departments as d','d.id','=','p.department_id')
            ->where(function ($q): void {
                $q->whereNull('d.id')->orWhereRaw('p.division_id IS NOT d.division_id');
            })->count();
        if ($inconsistent > 0 || (DB::getDriverName() === 'sqlite' && DB::select('PRAGMA foreign_key_check'))) {
            throw new RuntimeException('Organization hierarchy conversion failed referential integrity checks.');
        }
        Schema::table('divisions', function (Blueprint $table): void {
            $table->unique('name', 'divisions_top_level_name_unique');
        });
        // Positions are now unique within their Department, not Division.
        Schema::table('positions', function (Blueprint $table): void {
            $table->dropUnique(['division_id','name']);
            $table->unique(['department_id','name']);
        });
    }

    public function down(): void
    {
        // Reverting re-parenting by schema rollback would discard the original
        // department/division pairing. Restore the pre-deploy SQLite backup
        // instead of attempting a lossy reverse migration.
        throw new RuntimeException('Restore the pre-hierarchy database backup to revert this migration safely.');
    }
};
