<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uploaded_by')->nullable();
            $table->string('storage_disk', 30)->default('local');
            $table->string('storage_path', 512);
            $table->string('original_filename')->nullable();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->string('processing_status', 20)->default('pending');
            $table->char('checksum', 64)->nullable();
            $table->text('processing_error')->nullable();
            $table->timestamps();

            $table->unique(['storage_disk', 'storage_path']);
            $table->index(['uploaded_by', 'created_at']);
            $table->index(['processing_status', 'created_at']);
            $table->index('checksum');
            $table->foreign('uploaded_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_assets');
    }
};
