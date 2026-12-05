<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('plan_id');
            $table->string('status', 20)->default('active');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->boolean('is_demo')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'status', 'ends_at']);
            $table->index(['plan_id', 'status']);
            $table->index(['status', 'ends_at']);
            $table->index('created_at');

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('plan_id')->references('id')->on('plans')->restrictOnDelete();
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_demo_check CHECK (is_demo = 1)');
            DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_period_check CHECK (ends_at IS NULL OR starts_at < ends_at)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
