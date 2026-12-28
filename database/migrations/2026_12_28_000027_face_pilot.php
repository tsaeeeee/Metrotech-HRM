<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_punches', function (Blueprint $t) {
            $t->string('evidence_private_path', 320)->nullable()->change();
            $t->char('evidence_sha256', 64)->nullable()->change();
            $t->string('evidence_type', 24)->default('photo');
        });
        Schema::create('employee_face_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('pilot_slot')->unique()->default(1);
            $t->foreignId('employee_id')->unique()->constrained();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('authorized_by')->constrained('users');
            $t->dateTime('authorized_until');
            $t->text('embedding_encrypted')->nullable();
            $t->string('model_version')->nullable();
            $t->dateTime('enrolled_at')->nullable();
            $t->timestamps();
        });
        Schema::create('attendance_face_verifications', function (Blueprint $t) {
            // One row per challenge. Never store frames or probe vectors.
            $t->uuid('id')->primary();
            $t->foreignId('employee_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->unsignedBigInteger('profile_id');
            $t->foreignId('shift_assignment_id')->nullable()->constrained();
            $t->foreignId('attendance_punch_id')->nullable()->unique()->constrained();
            $t->string('purpose', 8);
            $t->string('poses', 7);
            $t->string('session_hash', 64)->nullable();
            $t->dateTime('expires_at')->index();
            $t->dateTime('consumed_at')->nullable();
            $t->dateTime('verified_at')->nullable();
            $t->string('model_version');
            $t->float('threshold');
            $t->float('similarity_score')->nullable();
            $t->boolean('liveness_passed')->nullable();
            $t->string('device_info', 48);
            $t->string('result', 24)->default('issued');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('attendance_punches')->where('evidence_type', '!=', 'photo')->exists()
            || DB::table('employee_face_profiles')->exists() || DB::table('attendance_face_verifications')->exists()) {
            throw new RuntimeException('Disable the pilot in configuration. Do not discard evidence via migration rollback.');
        }
        Schema::dropIfExists('attendance_face_verifications');
        Schema::dropIfExists('employee_face_profiles');
        Schema::table('attendance_punches', function (Blueprint $t) {
            $t->dropColumn('evidence_type');
            $t->string('evidence_private_path', 320)->nullable(false)->change();
            $t->char('evidence_sha256', 64)->nullable(false)->change();
        });
    }
};
