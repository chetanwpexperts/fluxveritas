<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('member_invitations',function(Blueprint $t){
            $t->id();$t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->string('email',255);$t->string('role',30);$t->string('token_hash',64)->unique();
            $t->timestamp('expires_at');$t->timestamp('accepted_at')->nullable();$t->timestamp('revoked_at')->nullable();$t->timestamps();
            $t->index(['organization_id','email']);
        });
        Schema::create('membership_audits',function(Blueprint $t){
            $t->id();$t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action',40);$t->unsignedBigInteger('subject_id');$t->json('details')->nullable();$t->timestamps();
            $t->index(['organization_id','id']);
        });
    }
    public function down(): void {Schema::dropIfExists('membership_audits');Schema::dropIfExists('member_invitations');}
};
