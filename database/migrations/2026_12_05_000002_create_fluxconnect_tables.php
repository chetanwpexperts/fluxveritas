<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('tool_connections', function(Blueprint $t) {
            $t->id(); $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->string('driver',50); $t->string('resource',200); $t->text('credential');
            $t->timestamp('last_synced_at')->nullable(); $t->timestamps();
            $t->unique(['organization_id','driver','resource']);
        });
        Schema::create('integration_events', function(Blueprint $t) {
            $t->id(); $t->foreignId('tool_connection_id')->constrained()->cascadeOnDelete();
            $t->string('external_id',191); $t->string('kind',50); $t->timestamp('occurred_at');
            $t->json('metadata'); $t->timestamps();
            $t->unique(['tool_connection_id','external_id']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('integration_events'); Schema::dropIfExists('tool_connections');
    }
};
