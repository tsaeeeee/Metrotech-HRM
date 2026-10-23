<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::table('employees', fn (Blueprint $table) => $table->date('employment_started_on')->nullable());
        Schema::create('leave_allowances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('period_from'); $table->date('period_to');
            $table->unsignedSmallInteger('entitlement')->default(12);
            $table->unsignedSmallInteger('carryover')->default(0);
            $table->unsignedSmallInteger('opening_used')->default(0);
            $table->boolean('legacy_reviewed')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['employee_id','period_from']);
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->json('annual_work_dates')->nullable();
            $table->date('event_date')->nullable();
            $table->string('supporting_reference', 255)->nullable();
            $table->boolean('basis_verified')->default(false);
        });
    }
    public function down(): void
    {
        Schema::table('leave_requests', fn (Blueprint $table) => $table->dropColumn(['annual_work_dates','event_date','supporting_reference','basis_verified']));
        Schema::dropIfExists('leave_allowances');
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('employment_started_on'));
    }
};
