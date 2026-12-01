<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->foreignId('group_leader_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('leave_requests', fn (Blueprint $table) => $table->string('document_path')->nullable());
        Schema::table('leave_allowances', function (Blueprint $table) {
            $table->string('evaluation_ref')->nullable();
            $table->string('carryover_ref')->nullable();
            $table->string('advance_ref')->nullable();
        });
        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->unsignedSmallInteger('unpaid_break_minutes')->nullable();
            $table->unsignedSmallInteger('effective_minutes')->nullable();
            $table->unsignedInteger('late_seconds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_sessions', fn (Blueprint $table) => $table->dropColumn(['unpaid_break_minutes','effective_minutes','late_seconds']));
        Schema::table('leave_requests', fn (Blueprint $table) => $table->dropColumn('document_path'));
        Schema::table('leave_allowances', fn (Blueprint $table) => $table->dropColumn(['evaluation_ref','carryover_ref','advance_ref']));
        Schema::table('teams', function (Blueprint $table) {
            $table->dropForeign(['group_leader_id']);
            $table->dropColumn('group_leader_id');
        });
    }
};
