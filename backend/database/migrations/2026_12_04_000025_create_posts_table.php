<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('entry_id')->nullable();
            $table->longText('content')->nullable();
            $table->string('status', 20)->default('unpublished');
            $table->dateTime('published_at')->nullable();
            $table->dateTime('unpublished_at')->nullable();
            $table->timestamps();

            $table->unique('entry_id');
            $table->index(['user_id', 'status', 'created_at']);
            $table->index(['status', 'published_at', 'id']);
            $table->index('created_at');

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('entry_id')->references('id')->on('entries')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
