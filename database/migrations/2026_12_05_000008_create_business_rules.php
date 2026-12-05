<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('business_rules',function(Blueprint $t){
            $t->id(); $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->string('name',120); $t->string('condition',32); $t->string('source_type',20)->nullable();
            $t->string('event_kind',80)->nullable(); $t->unsignedInteger('window_hours'); $t->unsignedInteger('threshold');
            $t->boolean('enabled')->default(true); $t->timestamp('next_evaluation_at')->nullable();
            $t->timestamp('last_evaluated_at')->nullable(); $t->boolean('last_matched')->default(false); $t->timestamps();
            $t->index(['enabled','next_evaluation_at']);
        });
        Schema::create('business_alerts',function(Blueprint $t){
            $t->id(); $t->foreignId('business_rule_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('observed_count'); $t->timestamp('window_start'); $t->timestamp('window_end');
            $t->timestamp('acknowledged_at')->nullable(); $t->timestamps();
            $t->index(['business_rule_id','acknowledged_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('business_alerts'); Schema::dropIfExists('business_rules'); }
};
