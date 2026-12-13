<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->unsignedSmallInteger('joining_year')->nullable();
            $table->string('region', 100)->nullable();
            foreach (['ktp_number', 'phone_number', 'emergency_contact', 'emergency_phone'] as $field) {
                $table->text($field)->nullable(); // encrypted values have variable length
            }
            $table->boolean('activation_deferred')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['joining_year', 'region', 'ktp_number', 'phone_number',
                'emergency_contact', 'emergency_phone', 'activation_deferred']);
        });
    }
};
