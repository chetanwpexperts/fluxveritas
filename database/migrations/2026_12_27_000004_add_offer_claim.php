<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // A keyed hash of the owner's mailbox, so one person cannot claim the launch offer twice.
        Schema::table('organizations', function (Blueprint $t) {
            $t->string('offer_claim_hash', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $t) {
            $t->dropIndex(['offer_claim_hash']);
            $t->dropColumn('offer_claim_hash');
        });
    }
};
