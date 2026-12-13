<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tracker_status_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tracker_id');
            $table->string('old_status', 20)->nullable();
            $table->string('new_status', 20);
            $table->dateTime('occurred_at');
            $table->date('effective_date');

            $table->index(['tracker_id', 'occurred_at']);
            $table->index(['tracker_id', 'effective_date']);
            $table->foreign('tracker_id')->references('id')->on('trackers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracker_status_events');
    }
};
