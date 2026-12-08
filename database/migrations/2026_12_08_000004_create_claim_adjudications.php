<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('claim_adjudications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            // The claim's version at the moment this adjudication was made. A later
            // revision (version bump) leaves this row in place as history but makes it
            // no longer "current" - this is how Truth-04 represents a superseded conclusion
            // without rewriting or deleting the historical record.
            $table->unsignedSmallInteger('claim_version');
            $table->string('resolution', 16);
            $table->text('rationale');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at');
            $table->index(['claim_id', 'claim_version'], 'claim_adjudications_version_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_adjudications');
    }
};
