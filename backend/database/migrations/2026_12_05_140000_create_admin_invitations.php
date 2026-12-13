<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            $table->boolean('recovery_required')->default(false);
        });

        Schema::create('admin_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('admins')->cascadeOnDelete();
            $table->foreignId('issued_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('purpose', 32);
            $table->string('token_hash', 64)->unique();
            $table->unsignedInteger('auth_version');
            $table->string('recipient_email', 254);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['admin_id', 'purpose', 'revoked_at', 'consumed_at'], 'admin_invitations_target_state');
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_invitations');
        Schema::table('admins', fn (Blueprint $table) => $table->dropColumn('recovery_required'));
    }
};
