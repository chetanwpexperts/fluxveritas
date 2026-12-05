<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('integration_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 50);
            $table->string('model', 160);
            $table->text('credential');
            $table->boolean('enabled')->default(false);
            $table->timestamps();
            $table->unique(['organization_id', 'provider']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('integration_connections');
    }
};
