<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_versions', function (Blueprint $table) {
            $table->foreignId('assigned_to_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->dateTime('assigned_at')->nullable();
            $table->char('approved_file_checksum', 64)->nullable();
            $table->unsignedInteger('approved_book_revision')->nullable();
            $table->index(['assigned_to_admin_id', 'status'], 'versions_assignment_status');
        });
        Schema::table('products', fn (Blueprint $table) => $table->string('publication_status_before_suspension', 20)->nullable());
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('publication_status_before_suspension'));
        Schema::table('product_versions', function (Blueprint $table) {
            $table->dropForeign(['assigned_to_admin_id']);
            $table->dropIndex('versions_assignment_status');
            $table->dropColumn(['assigned_to_admin_id', 'assigned_at', 'approved_file_checksum', 'approved_book_revision']);
        });
    }
};
