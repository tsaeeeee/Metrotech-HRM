<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('leave_case_allowances', function (Blueprint $t) {
            $t->id(); $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->string('type',24); $t->date('event_date');
            $t->date('period_from')->nullable(); $t->date('period_to')->nullable();
            $t->unsignedSmallInteger('entitlement')->nullable(); $t->unsignedSmallInteger('opening_used')->default(0);
            $t->string('supporting_reference')->nullable(); $t->unsignedInteger('version')->default(1);
            $t->foreignId('updated_by')->constrained('users')->restrictOnDelete(); $t->timestamps();
            $t->unique(['employee_id','type','event_date'],'leave_case_unique');
        });
        Schema::table('leave_requests', fn (Blueprint $t) => $t->json('entitlement_dates')->nullable());
        Schema::table('weekly_timesheets', fn (Blueprint $t) => $t->unsignedInteger('correction_cycle')->nullable());
    }
    public function down(): void
    {
        Schema::table('weekly_timesheets', fn (Blueprint $t) => $t->dropColumn('correction_cycle'));
        Schema::table('leave_requests', fn (Blueprint $t) => $t->dropColumn('entitlement_dates'));
        Schema::dropIfExists('leave_case_allowances');
    }
};
