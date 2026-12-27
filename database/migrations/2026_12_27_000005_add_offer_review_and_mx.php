<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $t) {
            $t->timestamp('offer_requested_at')->nullable()->index();
            $t->timestamp('offer_rejected_at')->nullable();
        });
        // Mail servers and their addresses that serve temporary inbox domains, learned from the domain list.
        Schema::create('disposable_mail_servers', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 8); // host or ip
            $t->string('value', 255);
            $t->unsignedInteger('domains')->default(0);
            $t->timestamp('updated_at')->nullable();
            $t->unique(['kind', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disposable_mail_servers');
        Schema::table('organizations', function (Blueprint $t) {
            $t->dropIndex(['offer_requested_at']);
            $t->dropColumn(['offer_requested_at', 'offer_rejected_at']);
        });
    }
};
