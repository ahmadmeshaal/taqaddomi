<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_appeals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('moderation_action_id');
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable();
            $table->text('resolution')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'moderation_action_id']);
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'status']);
            $table->index('moderation_action_id');
            $table->index(['reviewed_by', 'resolved_at']);

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('moderation_action_id')->references('id')->on('moderation_actions')->restrictOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('admins')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_appeals');
    }
};
