<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entry_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id');
            $table->foreignId('media_asset_id')->nullable();
            $table->string('external_url', 2048)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['entry_id', 'sort_order']);
            $table->index('media_asset_id');
            $table->foreign('entry_id')->references('id')->on('entries')->cascadeOnDelete();
            $table->foreign('media_asset_id')->references('id')->on('media_assets')->restrictOnDelete();
        });

        // Laravel's schema builder does not expose table CHECK constraints.
        // SQLite doesn't support ALTER TABLE ADD CONSTRAINT CHECK, so only add for non-SQLite.
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement(<<<'SQL'
                ALTER TABLE entry_media
                ADD CONSTRAINT entry_media_exactly_one_source_check CHECK (
                    (media_asset_id IS NOT NULL AND external_url IS NULL)
                    OR (media_asset_id IS NULL AND external_url IS NOT NULL)
                )
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('entry_media');
    }
};
