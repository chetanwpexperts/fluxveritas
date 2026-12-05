<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('workflows',function(Blueprint $t){
            $t->id(); $t->foreignId('business_rule_id')->constrained()->cascadeOnDelete();
            $t->string('name',120); $t->string('action',40); $t->boolean('requires_approval')->default(true);
            $t->boolean('enabled')->default(true); $t->timestamps();
        });
        Schema::create('workflow_runs',function(Blueprint $t){
            $t->id(); $t->foreignId('workflow_id')->constrained()->cascadeOnDelete();
            $t->foreignId('business_alert_id')->constrained()->cascadeOnDelete();
            $t->string('status',24); $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable(); $t->timestamp('finished_at')->nullable();
            $t->string('error_code',40)->nullable(); $t->timestamps();
            $t->unique(['workflow_id','business_alert_id']); $t->index(['status','id']);
        });
        Schema::create('workflow_review_items',function(Blueprint $t){
            $t->id(); $t->foreignId('workflow_run_id')->unique()->constrained()->cascadeOnDelete();
            $t->timestamp('completed_at')->nullable(); $t->timestamps();
        });
    }
    public function down(): void {
        Schema::dropIfExists('workflow_review_items'); Schema::dropIfExists('workflow_runs'); Schema::dropIfExists('workflows');
    }
};
