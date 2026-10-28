<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::create('workflow_mail',function(Blueprint $t){
  $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
  $t->string('source'); $t->unsignedBigInteger('record_id'); $t->string('action'); $t->string('audience');
  $t->string('topic'); $t->string('event_key'); $t->string('status')->default('pending');
  $t->timestamps(); $t->unique(['user_id','event_key']); $t->index(['user_id','topic','status']);
 }); }
 public function down(): void { Schema::dropIfExists('workflow_mail'); }
};
