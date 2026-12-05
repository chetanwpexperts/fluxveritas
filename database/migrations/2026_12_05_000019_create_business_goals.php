<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('business_goals',function(Blueprint $t){
            $t->id();$t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('title',150);$t->string('metric',40);$t->string('direction',10);
            $t->unsignedInteger('target');$t->date('due_date');
            $t->string('status',20)->default('active');$t->timestamps();
            $t->index(['organization_id','id']);
        });
        Schema::create('business_goal_observations',function(Blueprint $t){
            $t->id();$t->foreignId('business_goal_id')->constrained()->cascadeOnDelete();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedBigInteger('observed_value')->nullable();$t->string('assessment',30);
            $t->string('coverage',30);$t->timestamp('captured_at');
            $t->index(['business_goal_id','id']);
        });
    }
    public function down(): void {Schema::dropIfExists('business_goal_observations');Schema::dropIfExists('business_goals');}
};
