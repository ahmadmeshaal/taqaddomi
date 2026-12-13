<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('auth_version')->default(1);
        });
        Schema::table('moderation_actions', fn (Blueprint $table) => $table->string('issuer_role', 20)->nullable());
        Schema::create('user_moderation_requests', function (Blueprint $table) {
            $table->foreignId('admin_id')->constrained('admins')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('key_hash', 64);
            $table->char('request_hash', 64);
            $table->json('response');
            $table->primary(['admin_id', 'user_id', 'key_hash'], 'user_moderation_request_scope');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_moderation_requests');
        Schema::table('moderation_actions', fn (Blueprint $table) => $table->dropColumn('issuer_role'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('auth_version'));
    }
};
