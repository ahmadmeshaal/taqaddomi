<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_sessions', function (Blueprint $table) {
            $table->string('session_ref', 64)->nullable()->unique();
            $table->unsignedInteger('auth_version')->nullable();
            $table->unsignedBigInteger('reauthenticated_at')->nullable();
            $table->unsignedBigInteger('revoked_at')->nullable();
            $table->index(['user_id', 'last_activity', 'id'], 'admin_sessions_owner_activity_index');
        });
    }

    public function down(): void
    {
        Schema::table('admin_sessions', function (Blueprint $table) {
            $table->dropIndex('admin_sessions_owner_activity_index');
            $table->dropUnique(['session_ref']);
            $table->dropColumn(['session_ref', 'auth_version', 'reauthenticated_at', 'revoked_at']);
        });
    }
};
