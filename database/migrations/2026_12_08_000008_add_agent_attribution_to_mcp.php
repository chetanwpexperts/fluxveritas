<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The agent identity this connection acts as. Null for connections that have not
        // executed anything since Governance-02; assigned on the next execution request.
        Schema::table('mcp_connections', fn (Blueprint $t) => $t->char('agent_identity', 64)->nullable());
        // Position of this run's authorization decision in the organization's agent action ledger.
        Schema::table('mcp_runs', fn (Blueprint $t) => $t->unsignedBigInteger('ledger_sequence')->nullable());
    }

    public function down(): void
    {
        Schema::table('mcp_runs', fn (Blueprint $t) => $t->dropColumn('ledger_sequence'));
        Schema::table('mcp_connections', fn (Blueprint $t) => $t->dropColumn('agent_identity'));
    }
};
