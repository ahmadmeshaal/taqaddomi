<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id');
            $table->foreignId('sender_id')->nullable();
            $table->string('type', 30);
            $table->text('content')->nullable();
            $table->foreignId('media_asset_id')->nullable();
            $table->foreignId('shared_post_id')->nullable();
            $table->foreignId('shared_tracker_id')->nullable();
            $table->char('client_message_id', 36)->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['sender_id', 'client_message_id']);
            $table->index(['conversation_id', 'id']);
            $table->index(['conversation_id', 'created_at']);
            $table->index(['sender_id', 'created_at']);
            $table->index('media_asset_id');
            $table->index('shared_post_id');
            $table->index('shared_tracker_id');

            $table->foreign('conversation_id')->references('id')->on('conversations')->cascadeOnDelete();
            $table->foreign('sender_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('media_asset_id')->references('id')->on('media_assets')->nullOnDelete();
            $table->foreign('shared_post_id')->references('id')->on('posts')->nullOnDelete();
            $table->foreign('shared_tracker_id')->references('id')->on('trackers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
