<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();

            // Basic information
            $table->string('full_name', 80);
            $table->string('username', 24)->unique();
            $table->string('email', 254)->unique();
            $table->string('password')->nullable();
            $table->date('date_of_birth');

            // Authentication
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();

            // Role & account
            $table->string('role', 20)->default('user');
            $table->string('account_status', 30)->default('active');
            $table->string('account_visibility', 20)->default('private');

            // Profile
            $table->string('bio', 300)->nullable();
            $table->string('occupation', 80)->nullable();
            $table->string('country', 80)->nullable();
            $table->string('city', 100)->nullable();
            $table->json('external_links')->nullable();
            $table->json('profile_preferences')->nullable();

            // Media
            $table->unsignedBigInteger('avatar_media_id')->nullable();
            $table->unsignedBigInteger('cover_media_id')->nullable();

            // Email & username changes
            $table->string('pending_email', 254)->nullable();
            $table->char('verification_token_hash', 64)->nullable();
            $table->dateTime('verification_expires_at')->nullable();
            $table->dateTime('username_changed_at')->nullable();

            // Legal consent
            $table->string('terms_version', 30)->nullable();
            $table->dateTime('terms_accepted_at')->nullable();
            $table->string('privacy_policy_version', 30)->nullable();
            $table->dateTime('privacy_acknowledged_at')->nullable();

            // Account lifecycle
            $table->dateTime('deactivated_at')->nullable();
            $table->dateTime('deletion_requested_at')->nullable();

            $table->timestamps();

            $table->index(['account_status', 'account_visibility']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
