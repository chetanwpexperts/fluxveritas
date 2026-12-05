<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('mcp_connections',fn(Blueprint $t)=>$t->json('allowed_tools')->nullable());
        Schema::create('mcp_runs',function(Blueprint $t){
            $t->id();$t->foreignId('mcp_connection_id')->constrained()->cascadeOnDelete();
            $t->string('tool',128);$t->text('arguments');$t->string('configuration_digest',64);
            $t->string('status',24);$t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();$t->timestamp('finished_at')->nullable();
            $t->text('result')->nullable();$t->timestamps();$t->index(['mcp_connection_id','status']);
        });
    }
    public function down(): void {Schema::dropIfExists('mcp_runs');Schema::table('mcp_connections',fn(Blueprint $t)=>$t->dropColumn('allowed_tools'));}
};
