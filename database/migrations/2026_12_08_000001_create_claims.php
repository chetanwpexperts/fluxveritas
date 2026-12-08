<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->char('identity', 64);
            $table->unsignedSmallInteger('identity_version');
            $table->string('subject_type', 64);
            $table->unsignedBigInteger('subject_id');
            $table->string('claim_key', 128);
            $table->unsignedSmallInteger('version')->default(1);
            $table->text('statement');
            $table->string('status', 16)->default('open');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'identity'], 'claims_tenant_identity_unique');
            $table->index(['organization_id', 'subject_type', 'subject_id'], 'claims_tenant_subject_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claims');
    }
};
