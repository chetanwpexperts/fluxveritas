<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('evidence_provenance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->char('identity',64);
            $table->unsignedSmallInteger('identity_version');
            $table->string('source_kind',32);
            $table->unsignedBigInteger('source_id');
            $table->string('source_type',64);
            $table->unsignedBigInteger('subject_id');
            $table->unsignedSmallInteger('source_version');
            $table->string('source_occurred_at',20);
            $table->string('captured_at',20);
            $table->char('digest',64);
            $table->unique(['organization_id','identity'],'evidence_tenant_identity_unique');
            $table->unique(['organization_id','source_kind','source_id'],'evidence_tenant_source_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_provenance');
    }
};
