<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tracker_follows', function (Blueprint $table) {
            $table->foreignId('user_id');
            $table->foreignId('tracker_id');
            $table->timestamps();

            $table->primary(['user_id', 'tracker_id']);
            $table->index(['tracker_id', 'created_at']);

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('tracker_id')->references('id')->on('trackers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracker_follows');
    }
};
