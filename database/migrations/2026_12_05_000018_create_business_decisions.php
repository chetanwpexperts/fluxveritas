<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('business_decisions',function(Blueprint $t){
            $t->id();$t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('title',150);$t->text('rationale');$t->text('intended_outcome');
            $t->date('review_due_date')->nullable();$t->string('finding_key',40);
            $t->longText('evidence_snapshot');$t->timestamp('captured_at');
            $t->string('status',20)->default('open');$t->timestamps();
            $t->index(['organization_id','id']);
        });
        Schema::create('business_decision_reviews',function(Blueprint $t){
            $t->id();$t->foreignId('business_decision_id')->constrained()->cascadeOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('outcome',20);$t->text('notes');$t->longText('evidence_snapshot');
            $t->timestamp('captured_at');$t->timestamp('created_at');
            $t->unique('business_decision_id');
        });
    }
    public function down(): void {Schema::dropIfExists('business_decision_reviews');Schema::dropIfExists('business_decisions');}
};
