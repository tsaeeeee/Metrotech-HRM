<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('attendance_cases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->foreignId('team_id')->constrained()->restrictOnDelete();
            $t->foreignId('shift_assignment_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('leave_request_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('document_path')->nullable();
            $t->string('kind',24); $t->date('work_date'); $t->string('status',16);
            $t->json('proposed_roster')->nullable(); $t->string('roster_hash',64)->nullable();
            $t->text('reason'); $t->boolean('emergency')->default(false);
            $t->timestamp('scheduled_start')->nullable(); $t->timestamp('claimed_out')->nullable();
            $t->unsignedSmallInteger('unpaid_break_minutes')->nullable();
            $t->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('reviewed_at')->nullable(); $t->timestamp('decided_at')->nullable(); $t->text('decision_note')->nullable();
            $t->timestamps(); $t->index(['team_id','status']); $t->index(['employee_id','work_date','kind']);
        });
        Schema::create('attendance_activities', function (Blueprint $t) {
            $t->id(); $t->foreignId('attendance_case_id')->constrained()->restrictOnDelete();
            $t->timestamp('started_at'); $t->timestamp('ended_at'); $t->unsignedInteger('minutes');
            $t->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete(); $t->timestamp('verified_at')->nullable();
            $t->text('description'); $t->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('attendance_activities'); Schema::dropIfExists('attendance_cases');
    }
};
