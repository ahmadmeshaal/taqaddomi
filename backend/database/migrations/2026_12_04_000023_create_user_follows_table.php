<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follower_id');
            $table->foreignId('following_id');
            $table->string('status', 20)->default('pending');
            $table->dateTime('accepted_at')->nullable();
            $table->timestamps();

            $table->unique(['follower_id', 'following_id']);
            $table->index(['follower_id', 'status']);
            $table->index(['following_id', 'status', 'created_at']);

            $table->foreign('follower_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('following_id')->references('id')->on('users')->cascadeOnDelete();
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE user_follows ADD CONSTRAINT user_follows_distinct_users_check CHECK (follower_id <> following_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_follows');
    }
};
