<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_insights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('tracker_id')->nullable();
            $table->string('type', 30);
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->json('result')->nullable();
            $table->string('status', 20)->default('pending');
            $table->dateTime('generated_at')->nullable();
            $table->string('error_code', 50)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'type', 'created_at']);
            $table->index(['tracker_id', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'period_start', 'period_end']);

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('tracker_id')->references('id')->on('trackers')->cascadeOnDelete();
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE ai_insights ADD CONSTRAINT ai_insights_period_check CHECK (period_end IS NULL OR period_start IS NULL OR period_end >= period_start)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_insights');
    }
};
