<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->nullable();
            $table->foreignId('admin_id')->nullable();
            $table->string('target_type', 40);
            $table->unsignedBigInteger('target_id');
            $table->string('action_type', 50);
            $table->text('reason');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('revoked_by')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();

            $table->index(['target_type', 'target_id', 'status']);
            $table->index(['action_type', 'status', 'ends_at']);
            $table->index(['admin_id', 'created_at']);
            $table->index('report_id');
            $table->index(['status', 'ends_at']);

            $table->foreign('report_id')->references('id')->on('reports')->nullOnDelete();
            $table->foreign('admin_id')->references('id')->on('admins')->nullOnDelete();
            $table->foreign('revoked_by')->references('id')->on('admins')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_actions');
    }
};
