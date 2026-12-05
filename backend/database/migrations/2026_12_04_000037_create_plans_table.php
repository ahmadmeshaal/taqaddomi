<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 80);
            $table->decimal('price', 12, 3)->default('0.000');
            $table->char('currency', 3);
            $table->string('billing_period', 20);
            $table->json('feature_limits');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('slug');
            $table->index('is_active');
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE plans ADD CONSTRAINT plans_price_check CHECK (price >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
