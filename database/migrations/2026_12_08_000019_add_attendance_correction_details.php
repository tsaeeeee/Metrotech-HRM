<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('attendance_cases', function (Blueprint $table) {
            $table->timestamp('claimed_in')->nullable();
            $table->json('attendance_snapshot')->nullable();
        });
    }
    public function down(): void {
        Schema::table('attendance_cases',fn (Blueprint $table) => $table->dropColumn(['claimed_in','attendance_snapshot']));
    }
};
