<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('shift_assignment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->string('policy_type', 16);
            $table->date('work_date');
            $table->string('timezone', 64);
            $table->string('status', 24)->default('open')->index();
            $table->dateTime('clock_in_at_utc');
            $table->dateTime('clock_out_at_utc')->nullable();
            $table->unsignedInteger('elapsed_minutes')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'work_date']);
        });

        Schema::create('attendance_punches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_session_id')->constrained()->restrictOnDelete();
            $table->string('punch_type', 8);
            $table->dateTime('recorded_at_utc');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('accuracy_m');
            $table->foreignId('worksite_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('distance_m')->nullable();
            $table->string('evidence_private_path', 320);
            $table->char('evidence_sha256', 64);
            $table->json('flags')->nullable();
            $table->timestamps();
            $table->unique(['attendance_session_id', 'punch_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_punches');
        Schema::dropIfExists('attendance_sessions');
    }
};
