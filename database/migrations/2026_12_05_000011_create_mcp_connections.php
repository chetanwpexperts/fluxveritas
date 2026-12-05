<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('mcp_connections',function(Blueprint $t){
            $t->id();$t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->string('endpoint',200);$t->text('credential');$t->json('tools')->nullable();
            $t->timestamp('discovered_at')->nullable();$t->timestamps();
            $t->unique(['organization_id','endpoint']);
        });
    }
    public function down(): void {Schema::dropIfExists('mcp_connections');}
};
