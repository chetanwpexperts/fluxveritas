<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $t) {
            $t->timestamp('offer_granted_at')->nullable();
            $t->timestamp('offer_ends_at')->nullable()->index();
        });
        // One row holds the number of offers given, locked while granting so the cap holds under concurrent sign-ups.
        Schema::create('launch_offer_state', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->unsignedInteger('granted')->default(0);
        });
        DB::table('launch_offer_state')->insert(['id' => 1, 'granted' => 0]);
    }

    public function down(): void
    {
        Schema::dropIfExists('launch_offer_state');
        Schema::table('organizations', function (Blueprint $t) {
            $t->dropIndex(['offer_ends_at']);
            $t->dropColumn(['offer_granted_at', 'offer_ends_at']);
        });
    }
};
