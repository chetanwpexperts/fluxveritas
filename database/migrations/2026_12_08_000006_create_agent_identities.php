<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('agent_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->char('identity', 64)->unique();
            $table->unsignedSmallInteger('identity_version');
            $table->string('agent_key', 64);
            $table->string('display_name', 120);
            $table->string('kind', 24);
            // Every non-human actor has an accountable human sponsor in the same
            // organization; if that person is deactivated the agent loses authority.
            $table->foreignId('sponsor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16);
            $table->text('scopes');
            $table->timestamps();
            // A revoked agent keeps its row, so its key can never be silently reused.
            $table->unique(['organization_id', 'agent_key']);
        });
        Schema::create('agent_identity_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_identity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('event', 24);
            $table->string('status_after', 16);
            $table->text('scopes_after');
            $table->text('reason')->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->index(['agent_identity_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_identity_events');
        Schema::dropIfExists('agent_identities');
    }
};
