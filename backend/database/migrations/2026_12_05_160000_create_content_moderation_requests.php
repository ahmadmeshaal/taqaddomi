<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_moderation_requests', function (Blueprint $table) {
            $table->foreignId('admin_id')->constrained('admins')->cascadeOnDelete();
            $table->string('target_type', 20);
            $table->unsignedBigInteger('target_id');
            $table->char('key_hash', 64);
            $table->char('request_hash', 64);
            $table->json('response');
            $table->primary(['admin_id', 'target_type', 'target_id', 'key_hash'], 'content_moderation_request_scope');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_moderation_requests');
    }
};
