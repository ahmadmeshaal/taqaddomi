<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->nullable();
            $table->foreignId('product_version_id');
            $table->decimal('price_at_purchase', 12, 3);
            $table->char('currency', 3);
            $table->string('status', 20)->default('completed');
            $table->boolean('is_demo')->default(true);
            $table->dateTime('purchased_at');
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['buyer_id', 'product_version_id']);
            $table->index(['buyer_id', 'status', 'purchased_at']);
            $table->index(['product_version_id', 'status']);
            $table->index(['status', 'purchased_at']);
            $table->index(['currency', 'purchased_at']);

            $table->foreign('buyer_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('product_version_id')->references('id')->on('product_versions')->restrictOnDelete();
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE purchases ADD CONSTRAINT purchases_demo_check CHECK (is_demo = 1)');
            DB::statement('ALTER TABLE purchases ADD CONSTRAINT purchases_price_check CHECK (price_at_purchase >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchases');
    }
};
