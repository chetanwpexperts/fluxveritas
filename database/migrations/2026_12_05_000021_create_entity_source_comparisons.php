<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('entity_source_comparisons',function(Blueprint $t){
            $t->id();$t->foreignId('business_entity_id')->constrained()->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('left_type',30);$t->unsignedBigInteger('left_id');
            $t->string('right_type',30);$t->unsignedBigInteger('right_id');$t->timestamp('created_at');
            $t->unique(['business_entity_id','left_type','left_id','right_type','right_id'],'esc_pair_unique');
        });
    }
    public function down(): void {Schema::dropIfExists('entity_source_comparisons');}
};
