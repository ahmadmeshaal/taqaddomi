
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admins', function (Blueprint $table) {
            $table->id();

            // Basic information
            $table->string('full_name', 80);
            $table->string('username', 24)->unique();
            $table->string('email', 254)->unique();
            $table->string('password');

            // Role and status
            $table->enum('role', ['admin', 'super_admin'])
                ->default('admin');

            $table->boolean('is_active')->default(true);

            // Authentication
            $table->timestamp('last_login_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admins');
    }
};
