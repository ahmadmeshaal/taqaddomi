<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->default('direct');
            $table->foreignId('created_by')->nullable();
            $table->foreignId('requested_to')->nullable();
            $table->string('status', 20)->default('pending');
            $table->dateTime('accepted_at')->nullable();
            $table->string('direct_pair_key', 50)->nullable();
            $table->timestamps();

            $table->unique('direct_pair_key');
            $table->index(['created_by', 'status']);
            $table->index(['requested_to', 'status', 'created_at']);
            $table->index(['status', 'updated_at']);

            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('requested_to')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
