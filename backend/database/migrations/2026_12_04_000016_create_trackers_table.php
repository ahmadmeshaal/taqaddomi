<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trackers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('category_id')->nullable();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('type', 20);
            $table->string('status', 20)->default('active');
            $table->string('visibility', 20)->default('private');
            $table->date('start_date');
            $table->date('target_date')->nullable();
            $table->string('timezone', 64);
            $table->dateTime('completed_at')->nullable();
            $table->date('completed_on')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->foreignId('cover_media_id')->nullable();
            $table->char('color', 7)->nullable();
            $table->string('icon', 80)->nullable();
            $table->boolean('show_private_activity')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'archived_at']);
            $table->index(['category_id', 'status']);
            $table->index(['type', 'status']);
            $table->index('created_at');
            $table->index('completed_at');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('category_id')->references('id')->on('categories')->nullOnDelete();
            $table->foreign('cover_media_id')->references('id')->on('media_assets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trackers');
    }
};
