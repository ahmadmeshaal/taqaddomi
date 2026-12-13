<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tracker_id');
            $table->string('title', 150)->nullable();
            $table->longText('content')->nullable();
            $table->date('activity_date');
            $table->string('activity_timezone', 64);
            $table->date('original_local_date');
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->string('visibility', 20)->default('private');
            $table->boolean('streak_eligible')->default(false);
            $table->timestamps();

            $table->index(['tracker_id', 'activity_date']);
            $table->index(['tracker_id', 'streak_eligible', 'activity_date']);
            $table->index(['tracker_id', 'created_at']);
            $table->index('created_at');
            $table->foreign('tracker_id')->references('id')->on('trackers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entries');
    }
};
