<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('calendar_connections', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('google_subject')->unique(); $t->string('email');
            $t->text('access_token')->nullable(); $t->text('refresh_token')->nullable();
            $t->timestamp('expires_at')->nullable(); $t->string('notes_calendar_id')->nullable();
            $t->json('calendar_ids')->nullable(); $t->json('available_calendars')->nullable();
            $t->timestamp('synced_at')->nullable(); $t->string('sync_status')->default('pending');
            $t->timestamps();
        });
        Schema::create('calendar_notes', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->uuid('uid')->unique(); $t->string('title', 160); $t->text('content')->nullable();
            $t->date('note_date')->index(); $t->json('google_time')->nullable();
            $t->string('google_event_id')->nullable(); $t->string('google_etag')->nullable();
            $t->string('synced_hash', 64)->nullable(); $t->boolean('conflict')->default(false);
            $t->json('remote_copy')->nullable(); $t->unsignedInteger('version')->default(1);
            $t->softDeletes(); $t->timestamps();
            $t->unique(['user_id', 'google_event_id']);
        });
        Schema::create('calendar_events', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('calendar_id'); $t->string('event_id'); $t->string('title');
            $t->timestamp('starts_at'); $t->timestamp('ends_at'); $t->boolean('all_day');
            $t->text('url')->nullable(); $t->timestamps();
            $t->unique(['user_id','calendar_id','event_id']);
            $t->index(['user_id','starts_at']);
        });
        Schema::create('calendar_holidays', function (Blueprint $t) {
            $t->id(); $t->date('holiday_date')->index(); $t->string('name');
            $t->string('kind'); $t->timestamps(); $t->unique(['holiday_date','name']);
        });
        Schema::create('calendar_holiday_syncs', function (Blueprint $t) {
            $t->unsignedInteger('year')->primary(); $t->timestamp('synced_at')->nullable();
            $t->json('sources')->nullable(); $t->string('status')->default('pending'); $t->timestamps();
        });
    }
    public function down(): void
    {
        foreach (['calendar_events','calendar_notes','calendar_connections','calendar_holidays','calendar_holiday_syncs'] as $table) Schema::dropIfExists($table);
    }
};
