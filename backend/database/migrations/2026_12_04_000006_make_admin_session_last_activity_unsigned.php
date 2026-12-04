<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::connection()->pretending() && DB::table('admin_sessions')->where('last_activity', '<', 0)->exists()) {
            throw new RuntimeException('Resolve negative admin session timestamps before changing last_activity.');
        }

        Schema::table('admin_sessions', function (Blueprint $table) {
            $table->unsignedInteger('last_activity')->change();
        });
    }

    public function down(): void
    {
        Schema::table('admin_sessions', function (Blueprint $table) {
            $table->integer('last_activity')->change();
        });
    }
};
