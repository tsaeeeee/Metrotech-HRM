<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->unsignedSmallInteger('duration_minutes');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shift_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->foreignId('shift_template_id')->constrained()->restrictOnDelete();
            $table->foreignId('worksite_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->string('timezone', 64);
            $table->string('policy_type', 16);
            $table->dateTime('starts_at_utc');
            $table->dateTime('ends_at_utc');
            $table->string('status', 20)->default('scheduled')->index();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['work_date', 'status']);
            $table->index(['team_id', 'work_date']);
            $table->index(['employee_id', 'starts_at_utc', 'ends_at_utc']);
            // A work day is one logical shift, even if it crosses midnight.
            $table->unique(['employee_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_assignments');
        Schema::dropIfExists('shift_templates');
    }
};
