<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('verification_sent_at')->nullable();
            $table->timestamp('verification_reminded_24_at')->nullable();
            $table->timestamp('verification_reminded_7_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['verification_sent_at', 'verification_reminded_24_at', 'verification_reminded_7_at']));
    }
};
