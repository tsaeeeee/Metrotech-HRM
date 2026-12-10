<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('leave_backups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('leave_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->date('work_date');
            $t->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $t->string('roster_hash',64);
            $t->timestamps();
            $t->unique(['leave_request_id','work_date']);
            $t->index(['employee_id','work_date']);
        });
    }
    public function down(): void { Schema::dropIfExists('leave_backups'); }
};
