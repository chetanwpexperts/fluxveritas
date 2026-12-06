<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('business_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('event_type',64);
            $table->unsignedBigInteger('subject_id');
            $table->unsignedSmallInteger('schema_version');
            $table->timestamp('occurred_at');
            $table->unique(['organization_id','event_type','subject_id','schema_version'],'business_events_identity_unique');
            $table->index(['organization_id','id'],'business_events_tenant_cursor');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_events');
    }
};
