<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::connection()->pretending()) {
            if (DB::table('sessions')->where('last_activity', '<', 0)->exists()) {
                throw new RuntimeException('Resolve negative regular session timestamps before changing last_activity.');
            }

            $hasOrphans = DB::table('sessions as session')
                ->leftJoin('users as user', 'user.id', '=', 'session.user_id')
                ->whereNotNull('session.user_id')
                ->whereNull('user.id')
                ->exists();

            if ($hasOrphans) {
                throw new RuntimeException('Resolve regular sessions with missing users before adding the foreign key.');
            }
        }

        Schema::table('sessions', function (Blueprint $table) {
            $table->unsignedInteger('last_activity')->change();
            $table->dateTime('authenticated_at')->nullable();
            $table->dateTime('expires_at')->nullable()->index();
            $table->string('auth_context', 20)->nullable();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sessions', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropIndex(['expires_at']);
            $table->dropColumn(['authenticated_at', 'expires_at', 'auth_context']);
            $table->integer('last_activity')->change();
        });
    }
};
