<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('tasks',function(Blueprint $t){$t->string('priority',12)->default('normal');$t->date('due_date')->nullable();});
        Schema::create('task_comments',function(Blueprint $t){
            $t->id();$t->foreignId('task_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();$t->text('body');$t->timestamps();$t->index(['task_id','id']);
        });
        Schema::create('project_integrations',function(Blueprint $t){
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tool_connection_id')->constrained()->cascadeOnDelete();
            $t->primary(['project_id','tool_connection_id']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('project_integrations');Schema::dropIfExists('task_comments');
        Schema::table('tasks',fn(Blueprint $t)=>$t->dropColumn(['priority','due_date']));
    }
};
