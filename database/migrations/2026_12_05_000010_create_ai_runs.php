<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('ai_runs',function(Blueprint $t){
            $t->id(); $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->string('provider',50); $t->string('model',160); $t->string('purpose',20);
            $t->string('status',20); $t->unsignedSmallInteger('days')->nullable();
            $t->unsignedInteger('input_tokens')->nullable(); $t->unsignedInteger('output_tokens')->nullable();
            $t->text('result')->nullable(); $t->timestamps();
            $t->index(['organization_id','created_at']);
        });
        Schema::table('organizations',fn(Blueprint $t)=>$t->unsignedSmallInteger('ai_daily_limit')->default(5));
    }
    public function down(): void {
        Schema::table('organizations',fn(Blueprint $t)=>$t->dropColumn('ai_daily_limit'));
        Schema::dropIfExists('ai_runs');
    }
};
