<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Which signing scheme the source uses: OutraqHQ's own, Shopify or Razorpay.
        Schema::table('webhook_sources', function (Blueprint $t) {
            $t->string('provider', 16)->default('outraq');
        });
    }

    public function down(): void
    {
        Schema::table('webhook_sources', function (Blueprint $t) {
            $t->dropColumn('provider');
        });
    }
};
