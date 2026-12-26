<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Owner-assigned risk per permitted tool (low, medium, high; missing means medium)
        // and whether low-risk requests may run without a second click.
        Schema::table('mcp_connections', function (Blueprint $t) {
            $t->json('tool_risks')->nullable();
            $t->boolean('auto_run_low')->default(false);
        });
        // Risk captured when the request was made, and whether it ran under the low-risk policy.
        Schema::table('mcp_runs', function (Blueprint $t) {
            $t->string('risk', 8)->nullable();
            $t->boolean('auto_approved')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('mcp_runs', function (Blueprint $t) {
            $t->dropColumn(['risk', 'auto_approved']);
        });
        Schema::table('mcp_connections', function (Blueprint $t) {
            $t->dropColumn(['tool_risks', 'auto_run_low']);
        });
    }
};
