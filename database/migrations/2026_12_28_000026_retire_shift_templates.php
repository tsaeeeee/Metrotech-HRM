<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shift_templates', fn (Blueprint $table) => $table->softDeletes());
    }

    public function down(): void
    {
        Schema::table('shift_templates', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};
