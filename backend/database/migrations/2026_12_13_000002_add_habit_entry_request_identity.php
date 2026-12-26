<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entries', function (Blueprint $table) {
            $table->boolean('is_habit_check_in')->default(false);
            $table->char('habit_request_key', 64)->nullable();
            $table->char('habit_request_fingerprint', 64)->nullable();
            $table->unique(['tracker_id', 'habit_request_key'], 'entries_tracker_habit_request_unique');
        });
    }

    public function down(): void
    {
        Schema::table('entries', function (Blueprint $table) {
            $table->dropUnique('entries_tracker_habit_request_unique');
            $table->dropColumn(['is_habit_check_in', 'habit_request_key', 'habit_request_fingerprint']);
        });
    }
};
