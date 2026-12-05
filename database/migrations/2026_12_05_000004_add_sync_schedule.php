<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('tool_connections',function(Blueprint $t){
            $t->boolean('auto_sync')->default(false);
            $t->timestamp('next_sync_at')->nullable();
            $t->index(['auto_sync','next_sync_at']);
        });
    }
    public function down(): void {
        Schema::table('tool_connections',function(Blueprint $t){
            $t->dropIndex(['auto_sync','next_sync_at']); $t->dropColumn(['auto_sync','next_sync_at']);
        });
    }
};
