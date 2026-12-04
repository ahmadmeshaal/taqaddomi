<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('locale', 10)->default('ar');
            $table->string('theme', 10)->default('system');
            $table->string('timezone', 64)->default('Asia/Amman');
            $table->string('messaging_privacy', 30)->default('nobody');
            $table->json('notification_preferences');
            $table->dateTime('ai_consent_at')->nullable();
            $table->json('onboarding_state');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_settings');
    }
};
