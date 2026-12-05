<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocks', function (Blueprint $table) {
            $table->foreignId('blocker_id');
            $table->foreignId('blocked_id');
            $table->timestamps();

            $table->primary(['blocker_id', 'blocked_id']);
            $table->index('blocked_id');

            $table->foreign('blocker_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('blocked_id')->references('id')->on('users')->cascadeOnDelete();
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE blocks ADD CONSTRAINT blocks_distinct_users_check CHECK (blocker_id <> blocked_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('blocks');
    }
};
