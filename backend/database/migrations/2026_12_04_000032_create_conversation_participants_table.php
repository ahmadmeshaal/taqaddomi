<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_participants', function (Blueprint $table) {
            $table->foreignId('conversation_id');
            $table->foreignId('user_id');
            $table->foreignId('last_read_message_id')->nullable();
            $table->dateTime('joined_at')->default(DB::raw('(UTC_TIMESTAMP())'));

            $table->primary(['conversation_id', 'user_id']);
            $table->index(['user_id', 'conversation_id']);
            $table->index('last_read_message_id');

            $table->foreign('conversation_id')->references('id')->on('conversations')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_participants');
    }
};
