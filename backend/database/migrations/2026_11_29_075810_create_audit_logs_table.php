
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('actor_id')
                ->nullable()
                ->constrained('admins')
                ->nullOnDelete();

            $table->string('action', 100);

            $table->string('target_type', 50);
            $table->unsignedBigInteger('target_id')->nullable();

            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();

            $table->text('reason')->nullable();

            $table->string('request_id', 64)
                ->nullable()
                ->index();

            $table->dateTime('occurred_at');

            $table->index(['actor_id', 'occurred_at']);
            $table->index(['target_type', 'target_id']);
            $table->index(['action', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
