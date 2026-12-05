<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_profile_id');
            $table->foreignId('book_id')->nullable();
            $table->string('title', 200);
            $table->text('description');
            $table->string('type', 20);
            $table->foreignId('cover_media_id')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamps();

            $table->index(['creator_profile_id', 'status']);
            $table->index(['type', 'status']);
            $table->index(['status', 'created_at']);
            $table->index('book_id');

            $table->foreign('creator_profile_id')->references('id')->on('creator_profiles')->restrictOnDelete();
            $table->foreign('book_id')->references('id')->on('books')->nullOnDelete();
            $table->foreign('cover_media_id')->references('id')->on('media_assets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
