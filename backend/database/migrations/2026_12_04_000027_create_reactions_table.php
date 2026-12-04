<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reactions', function (Blueprint $table) {
            $table->foreignId('user_id');
            $table->foreignId('post_id');
            $table->string('type', 20);
            $table->timestamps();

            $table->primary(['user_id', 'post_id']);
            $table->index(['post_id', 'type']);
            $table->index('created_at');

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('post_id')->references('id')->on('posts')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reactions');
    }
};
