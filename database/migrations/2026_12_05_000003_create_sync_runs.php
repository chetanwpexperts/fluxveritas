<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('sync_runs', function(Blueprint $t) {
            $t->id(); $t->foreignId('tool_connection_id')->constrained()->cascadeOnDelete();
            $t->string('status',20)->default('queued'); $t->unsignedInteger('event_count')->nullable();
            $t->timestamp('started_at')->nullable(); $t->timestamp('finished_at')->nullable();
            $t->string('error_code',50)->nullable(); $t->timestamps();
            $t->index(['tool_connection_id','status']);
        });
    }
    public function down(): void { Schema::dropIfExists('sync_runs'); }
};
