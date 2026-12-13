<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id');
            $table->foreignId('media_asset_id')->nullable();
            $table->string('external_url', 2048)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['post_id', 'sort_order']);
            $table->index('media_asset_id');

            $table->foreign('post_id')->references('id')->on('posts')->cascadeOnDelete();
            $table->foreign('media_asset_id')->references('id')->on('media_assets')->restrictOnDelete();
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE post_media ADD CONSTRAINT post_media_exactly_one_source_check CHECK ((media_asset_id IS NULL) <> (external_url IS NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('post_media');
    }
};
