<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('claim_evidence_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->char('evidence_identity', 64);
            $table->string('relationship', 16);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            // Prevents the same evidence snapshot from being linked twice, so duplicate
            // evidence can never be double-counted as independent corroboration.
            $table->unique(['claim_id', 'evidence_identity'], 'claim_evidence_link_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_evidence_links');
    }
};
