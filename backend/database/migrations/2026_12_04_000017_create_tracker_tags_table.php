<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tracker_tags', function (Blueprint $table) {
            $table->foreignId('tracker_id');
            $table->foreignId('tag_id');
            $table->timestamps();

            $table->primary(['tracker_id', 'tag_id']);
            $table->index('tag_id');
            $table->foreign('tracker_id')->references('id')->on('trackers')->cascadeOnDelete();
            $table->foreign('tag_id')->references('id')->on('tags')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracker_tags');
    }
};
