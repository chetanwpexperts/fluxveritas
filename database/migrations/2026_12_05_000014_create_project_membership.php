<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('teams',function(Blueprint $t){
            $t->id();$t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->string('name',120);$t->string('department',120)->nullable();$t->timestamps();
            $t->unique(['organization_id','name']);
        });
        Schema::create('team_members',function(Blueprint $t){
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();$t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['team_id','user_id']);
        });
        Schema::table('projects',fn(Blueprint $t)=>$t->foreignId('team_id')->nullable()->constrained()->nullOnDelete());
        Schema::create('project_members',function(Blueprint $t){
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();$t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['project_id','user_id']);
        });
        Schema::table('tasks',fn(Blueprint $t)=>$t->index(['project_id','status'],'task_project_status_idx'));
    }
    public function down(): void {
        Schema::table('tasks',fn(Blueprint $t)=>$t->dropIndex('task_project_status_idx'));
        Schema::dropIfExists('project_members');
        Schema::table('projects',fn(Blueprint $t)=>$t->dropConstrainedForeignId('team_id'));
        Schema::dropIfExists('team_members');Schema::dropIfExists('teams');
    }
};
