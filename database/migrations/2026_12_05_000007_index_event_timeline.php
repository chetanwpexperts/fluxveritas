<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('integration_events',fn(Blueprint $t)=>$t->index(['tool_connection_id','occurred_at'],'integration_event_timeline_idx'));
        Schema::table('webhook_events',fn(Blueprint $t)=>$t->index(['webhook_source_id','occurred_at'],'webhook_event_timeline_idx'));
    }
    public function down(): void {
        Schema::table('integration_events',fn(Blueprint $t)=>$t->dropIndex('integration_event_timeline_idx'));
        Schema::table('webhook_events',fn(Blueprint $t)=>$t->dropIndex('webhook_event_timeline_idx'));
    }
};
