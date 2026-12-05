<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('webhook_sources',function(Blueprint $t){
            $t->id(); $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->uuid('public_id')->unique(); $t->string('name',120); $t->text('secret');
            $t->json('mapping'); $t->timestamps();
        });
        Schema::create('webhook_events',function(Blueprint $t){
            $t->id(); $t->foreignId('webhook_source_id')->constrained()->cascadeOnDelete();
            $t->string('external_id',191); $t->string('kind',80); $t->timestamp('occurred_at');
            $t->timestamps(); $t->unique(['webhook_source_id','external_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('webhook_events'); Schema::dropIfExists('webhook_sources'); }
};
