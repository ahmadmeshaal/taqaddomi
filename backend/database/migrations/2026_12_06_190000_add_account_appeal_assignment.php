<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_appeals', function (Blueprint $table) {
            $table->foreignId('assigned_to_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('assigned_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->dateTime('assigned_at')->nullable();
            $table->foreignId('escalated_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->dateTime('escalated_at')->nullable();
            $table->text('escalation_reason')->nullable();
            $table->index(['assigned_to_admin_id', 'status'], 'appeals_assignment_status');
        });
    }

    public function down(): void
    {
        Schema::table('account_appeals', function (Blueprint $table) {
            $table->dropForeign(['assigned_to_admin_id']);
            $table->dropForeign(['assigned_by_admin_id']);
            $table->dropForeign(['escalated_by_admin_id']);
            $table->dropIndex('appeals_assignment_status');
            $table->dropColumn(['assigned_to_admin_id', 'assigned_by_admin_id', 'assigned_at', 'escalated_by_admin_id', 'escalated_at', 'escalation_reason']);
        });
    }
};
