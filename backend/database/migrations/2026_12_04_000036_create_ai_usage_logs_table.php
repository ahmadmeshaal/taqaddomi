<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->string('feature_type', 30);
            $table->string('provider', 40);
            $table->string('model', 100)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->string('status', 20)->default('pending');
            $table->decimal('estimated_cost', 14, 6)->nullable();
            $table->char('cost_currency', 3)->nullable();
            $table->char('request_id', 36);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error_code', 50)->nullable();
            $table->timestamps();

            $table->unique('request_id');
            $table->index(['user_id', 'feature_type', 'created_at']);
            $table->index(['provider', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index(['feature_type', 'created_at']);
            $table->index('created_at');

            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
    }
};
