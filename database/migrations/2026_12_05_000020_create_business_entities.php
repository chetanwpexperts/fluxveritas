<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('business_entities',function(Blueprint $t){
            $t->id();$t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('name',150);$t->string('type',30);$t->timestamps();
            $t->index(['organization_id','id']);
        });
        Schema::create('business_entity_links',function(Blueprint $t){
            $t->id();$t->foreignId('business_entity_id')->constrained()->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('record_type',30);$t->unsignedBigInteger('record_id');
            $t->string('label_at_link',255);$t->string('relationship',30);$t->timestamps();
            $t->unique(['business_entity_id','record_type','record_id'],'be_links_entity_record_unique');
        });
    }
    public function down(): void {Schema::dropIfExists('business_entity_links');Schema::dropIfExists('business_entities');}
};
