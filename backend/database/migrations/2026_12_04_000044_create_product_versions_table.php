<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id');
            $table->unsignedInteger('version_number');
            $table->foreignId('file_media_id');
            $table->string('title_snapshot', 200);
            $table->text('description_snapshot');
            $table->foreignId('cover_media_id')->nullable();
            $table->decimal('price', 12, 3);
            $table->char('currency', 3);
            $table->string('status', 30)->default('draft');
            $table->foreignId('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'version_number']);
            $table->index(['product_id', 'status', 'version_number']);
            $table->index(['status', 'submitted_at']);
            $table->index(['reviewed_by', 'reviewed_at']);

            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('file_media_id')->references('id')->on('media_assets')->restrictOnDelete();
            $table->foreign('cover_media_id')->references('id')->on('media_assets')->restrictOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('admins')->nullOnDelete();
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE product_versions ADD CONSTRAINT product_versions_price_check CHECK (price >= 0)');
            DB::statement('ALTER TABLE product_versions ADD CONSTRAINT product_versions_number_check CHECK (version_number > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_versions');
    }
};
