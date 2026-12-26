<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Outbox of "needs approval" items. A scheduled command emails owners one summary
        // per workspace, so no request waits on mail and no separate queue worker is needed.
        Schema::create('approval_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 16);
            $t->unsignedBigInteger('subject_id');
            $t->string('summary', 300);
            $t->string('risk', 8)->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->unique(['kind', 'subject_id']);
            $t->index(['organization_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_notices');
    }
};
