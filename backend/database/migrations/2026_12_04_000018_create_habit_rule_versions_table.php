<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('habit_rule_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tracker_id');
            $table->string('rule_type', 20);
            $table->json('weekdays')->nullable();
            $table->string('frequency_period', 10)->nullable();
            $table->unsignedSmallInteger('target_count')->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();

            $table->unique(['tracker_id', 'effective_from']);
            $table->index(['tracker_id', 'effective_to']);
            $table->foreign('tracker_id')->references('id')->on('trackers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('habit_rule_versions');
    }
};
