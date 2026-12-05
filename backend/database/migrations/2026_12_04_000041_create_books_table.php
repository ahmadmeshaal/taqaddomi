<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_profile_id');
            $table->foreignId('source_tracker_id')->nullable();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('language', 10)->default('ar');
            $table->foreignId('cover_media_id')->nullable();
            $table->foreignId('pdf_media_id')->nullable();
            $table->json('source_manifest')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->string('export_status', 20)->default('not_requested');
            $table->unsignedInteger('exported_revision')->nullable();
            $table->dateTime('exported_at')->nullable();
            $table->timestamps();

            $table->index(['creator_profile_id', 'status']);
            $table->index('source_tracker_id');
            $table->index(['status', 'created_at']);
            $table->index(['export_status', 'updated_at']);

            $table->foreign('creator_profile_id')->references('id')->on('creator_profiles')->restrictOnDelete();
            $table->foreign('source_tracker_id')->references('id')->on('trackers')->nullOnDelete();
            $table->foreign('cover_media_id')->references('id')->on('media_assets')->nullOnDelete();
            $table->foreign('pdf_media_id')->references('id')->on('media_assets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('books');
    }
};
