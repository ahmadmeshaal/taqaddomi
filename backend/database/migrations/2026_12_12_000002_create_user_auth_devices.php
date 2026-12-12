<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_auth_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('session_hash', 64)->unique();
            $table->unsignedInteger('auth_version');
            $table->string('device', 80);
            $table->dateTime('authenticated_at');
            $table->dateTime('last_active_at');
            $table->dateTime('expires_at');
            $table->char('remember_hash', 64)->nullable();
            $table->dateTime('remember_expires_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->index(['user_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_auth_devices');
    }
};
