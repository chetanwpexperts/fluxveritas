<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Workspace-wide emergency stop for AI and automation. Null means running.
        Schema::table('organizations', function (Blueprint $t) {
            $t->timestamp('automation_paused_at')->nullable();
            $t->unsignedBigInteger('automation_paused_by')->nullable();
            $t->string('automation_pause_reason', 200)->nullable();
        });
        // Append-only history of every pause and resume.
        Schema::create('automation_pause_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action', 10);
            $t->string('reason', 200)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['organization_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_pause_events');
        Schema::table('organizations', function (Blueprint $t) {
            $t->dropColumn(['automation_paused_at', 'automation_paused_by', 'automation_pause_reason']);
        });
    }
};
