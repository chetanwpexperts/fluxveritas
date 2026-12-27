<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_platform_admin')->default(false);
        });
        Schema::table('organizations', function (Blueprint $t) {
            $t->timestamp('suspended_at')->nullable();
            $t->string('suspended_reason', 200)->nullable();
        });
        Schema::create('platform_admin_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action', 40);
            $t->unsignedBigInteger('organization_id')->nullable()->index();
            $t->unsignedBigInteger('target_user_id')->nullable();
            $t->string('detail', 300)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_admin_actions');
        Schema::table('organizations', function (Blueprint $t) {
            $t->dropColumn(['suspended_at', 'suspended_reason']);
        });
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('is_platform_admin');
        });
    }
};
