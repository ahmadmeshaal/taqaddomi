<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('verification_purpose', 30)->nullable()->after('verification_expires_at');
            // The existing composite index already covers account_status.
            $table->index('account_visibility');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['account_visibility']);
            $table->dropIndex(['created_at']);
            $table->dropColumn('verification_purpose');
        });
    }
};
