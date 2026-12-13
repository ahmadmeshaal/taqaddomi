
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('admin_id')
                ->nullable()
                ->constrained('admins')
                ->nullOnDelete();

            $table->string('event_type', 50);

            $table->string('ip_address', 45)->nullable();

            $table->text('user_agent')->nullable();

            $table->json('metadata')->nullable();

            $table->dateTime('occurred_at');

            $table->index(['event_type', 'occurred_at']);

            $table->index(['admin_id', 'occurred_at']);

            $table->index(['user_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
    }
};
