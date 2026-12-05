<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('workspace_plan_changes',function(Blueprint $t){
            $t->id();$t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->string('previous_plan',255);$t->string('new_plan',40);$t->timestamp('created_at');
            $t->index(['organization_id','id']);
        });
    }
    public function down(): void {Schema::dropIfExists('workspace_plan_changes');}
};
