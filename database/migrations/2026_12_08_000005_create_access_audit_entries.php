<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('access_audit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            // Nullable: a denial can occur before an actor is fully resolved (e.g. an
            // expired session), and the audit trail should still record that it happened.
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('permission', 64);
            $table->string('decision', 16);
            $table->string('resource_type', 64)->nullable();
            $table->string('resource_id', 64)->nullable();
            $table->text('reason')->nullable();
            // Integrity digest over the entry's own fields - tamper-evidence for a single
            // row, not a cryptographic signature and not an identity/dedup key: every
            // authorization decision is logged, even one identical to the row before it.
            $table->char('digest', 64);
            $table->timestamp('created_at');
            $table->index(['organization_id', 'id'], 'access_audit_org_recent_index');
            $table->index(['organization_id', 'actor_id'], 'access_audit_org_actor_index');
            $table->index(['organization_id', 'permission'], 'access_audit_org_permission_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_audit_entries');
    }
};
