<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('weekly_timesheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->date('week_start');
            $table->string('status', 24);
            $table->unsignedInteger('version')->default(1);
            $table->json('snapshot');
            $table->string('source_hash', 64);
            $table->json('returned_dates')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'team_id', 'week_start'], 'timesheet_employee_team_week');
            $table->index(['status', 'week_start']);
        });
        Schema::create('timesheet_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('weekly_timesheet_id')->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->unsignedInteger('return_version');
            $table->text('reason');
            $table->timestamp('proposed_in_utc')->nullable();
            $table->timestamp('proposed_out_utc')->nullable();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->string('type', 24);
            $table->date('date_from');
            $table->date('date_to');
            $table->text('reason');
            $table->string('status', 24)->default('pending');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->json('schedule_backup')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'status', 'date_from', 'date_to']);
        });
        Schema::create('workflow_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('weekly_timesheet_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('leave_request_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 40);
            $table->text('note')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_events');
        Schema::dropIfExists('timesheet_corrections');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('weekly_timesheets');
    }
};
