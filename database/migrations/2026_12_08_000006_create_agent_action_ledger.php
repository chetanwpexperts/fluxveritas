<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('agent_action_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            // Per-organization, gap-free position in the hash chain.
            $table->unsignedBigInteger('sequence');
            // Not a foreign key: attempts by unknown agent identities are recorded too.
            $table->char('agent_identity', 64);
            $table->string('scope', 64);
            $table->string('action', 64);
            $table->string('subject_type', 64)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            // Kept as a plain id (not a nullOnDelete FK) so deleting a user can never
            // rewrite a hashed ledger row.
            $table->unsignedBigInteger('on_behalf_of_user_id')->nullable();
            $table->string('decision', 8);
            $table->string('reason', 32)->nullable();
            // Stored as a fixed UTC string so the hashed value is identical on every database.
            $table->string('recorded_at', 20);
            $table->char('previous_hash', 64);
            $table->char('entry_hash', 64);
            $table->unique(['organization_id', 'sequence']);
            $table->index(['organization_id', 'agent_identity', 'sequence'], 'agent_action_ledger_agent_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_action_ledger');
    }
};
