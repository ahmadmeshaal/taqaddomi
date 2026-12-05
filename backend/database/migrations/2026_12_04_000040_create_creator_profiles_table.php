<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creator_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->string('expertise', 150);
            $table->text('professional_bio')->nullable();
            $table->string('public_author_name', 80);
            $table->string('status', 20)->default('active');
            $table->dateTime('approved_at');
            $table->timestamps();

            $table->unique('user_id');
            $table->index(['status', 'approved_at']);

            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creator_profiles');
    }
};
