
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_two_factor', function (Blueprint $table) {
            $table->id();

            $table->foreignId('admin_id')
                ->unique()
                ->constrained('admins')
                ->cascadeOnDelete();

            $table->text('encrypted_secret');

            $table->json('recovery_code_hashes');

            $table->dateTime('confirmed_at')->nullable();

            $table->unsignedBigInteger('last_used_time_step')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_two_factor');
    }
};
