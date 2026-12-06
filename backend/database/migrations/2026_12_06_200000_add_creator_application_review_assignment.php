<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('creator_applications', function (Blueprint $table) {
            $table->foreignId('assigned_to_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->dateTime('assigned_at')->nullable();
            $table->index(['assigned_to_admin_id', 'status'], 'creator_applications_assignment_status');
        });
    }

    public function down(): void
    {
        Schema::table('creator_applications', function (Blueprint $table) {
            $table->dropForeign(['assigned_to_admin_id']);
            $table->dropIndex('creator_applications_assignment_status');
            $table->dropColumn(['assigned_to_admin_id', 'assigned_at']);
        });
    }
};
