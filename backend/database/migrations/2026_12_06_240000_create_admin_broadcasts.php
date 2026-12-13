<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_broadcasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->constrained('admins');
            $table->string('audience', 32);
            $table->string('title', 120);
            $table->text('body');
            $table->string('status', 24);
            $table->unsignedBigInteger('cursor_id')->default(0);
            $table->unsignedBigInteger('audience_count');
            $table->char('idempotency_hash', 64);
            $table->char('request_hash', 64);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['actor_id', 'idempotency_hash']);
        });

        Schema::create('admin_broadcast_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('broadcast_id')->constrained('admin_broadcasts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('notification_id')->nullable();
            $table->string('status', 16);
            $table->timestamps();
            $table->unique(['broadcast_id', 'user_id']);
            $table->unique('notification_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_broadcast_deliveries');
        Schema::dropIfExists('admin_broadcasts');
    }
};
