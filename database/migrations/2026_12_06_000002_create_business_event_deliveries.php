<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('business_event_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_event_id')->constrained('business_events')->cascadeOnDelete();
            $table->string('consumer',48);
            $table->string('status',16)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('completed_at')->nullable();
            $table->string('error_code',32)->nullable();
            $table->unique(['business_event_id','consumer'],'business_delivery_identity');
            $table->index(['consumer','status','available_at','id'],'business_delivery_due');
        });
        Schema::create('business_event_receipts', function (Blueprint $table) {
            $table->foreignId('business_event_id')->constrained('business_events')->cascadeOnDelete();
            $table->string('consumer',48);
            $table->timestamp('received_at');
            $table->primary(['business_event_id','consumer'],'business_receipt_identity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_event_receipts');
        Schema::dropIfExists('business_event_deliveries');
    }
};
