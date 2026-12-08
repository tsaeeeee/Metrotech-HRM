<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('divisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['department_id', 'name']);
        });
        // SQLite can add a nullable REFERENCES column without rebuilding positions.
        // Rebuilding a parent table would fail while employee foreign keys are active.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE positions ADD COLUMN division_id INTEGER REFERENCES divisions(id) ON DELETE RESTRICT');
        } else {
            Schema::table('positions', fn (Blueprint $table) => $table->foreignId('division_id')->nullable()->constrained()->restrictOnDelete());
        }
        Schema::table('positions', function (Blueprint $table) {
            $table->dropUnique(['department_id', 'name']);
            $table->unique(['division_id', 'name']);
        });
        // Preserve existing position and employee IDs. HR may rename General later.
        foreach (DB::table('positions')->distinct()->pluck('department_id') as $department) {
            $id = DB::table('divisions')->insertGetId(['department_id'=>$department, 'name'=>'General',
                'is_active'=>true, 'created_at'=>now(), 'updated_at'=>now()]);
            DB::table('positions')->where('department_id', $department)->update(['division_id'=>$id]);
        }
    }

    public function down(): void
    {
        if (DB::table('positions')->select('department_id','name')->groupBy('department_id','name')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Resolve duplicate position names across divisions before rolling back.');
        }
        Schema::table('positions', function (Blueprint $table) {
            $table->dropUnique(['division_id','name']);
            $table->unique(['department_id','name']);
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE positions DROP COLUMN division_id');
        } else {
            Schema::table('positions', fn (Blueprint $table) => $table->dropConstrainedForeignId('division_id'));
        }
        Schema::dropIfExists('divisions');
    }
};
