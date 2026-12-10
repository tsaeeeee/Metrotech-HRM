<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('employee_access_invitations', function (Blueprint $table) {
            $table->string('delivery_status', 32)->nullable();
            $table->timestamp('delivery_updated_at')->nullable();
        });
    }
    public function down(): void {
        Schema::table('employee_access_invitations', fn (Blueprint $table) => $table->dropColumn(['delivery_status','delivery_updated_at']));
    }
};
