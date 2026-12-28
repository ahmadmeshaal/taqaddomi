<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('visibility', 20)->default('public');
            $table->uuid('client_request_id')->nullable();
            $table->char('request_fingerprint', 64)->nullable();
            $table->unique(['user_id', 'client_request_id'], 'posts_author_request_unique');
        });
    }

    public function down(): void
    {
        // The earlier schema treats every published post as public.
        DB::table('posts')->where('visibility', '<>', 'public')->where('status', 'published')
            ->update(['status' => 'unpublished', 'unpublished_at' => now(), 'updated_at' => now()]);

        Schema::table('posts', function (Blueprint $table) {
            $table->dropUnique('posts_author_request_unique');
            $table->dropColumn(['visibility', 'client_request_id', 'request_fingerprint']);
        });
    }
};
