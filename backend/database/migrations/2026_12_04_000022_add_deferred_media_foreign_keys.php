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
            foreach ([
                'users' => ['avatar_media_id', 'cover_media_id'],
                'data_exports' => ['file_media_id'],
            ] as $table => $columns) {
                foreach ($columns as $column) {
                    $hasOrphans = DB::table($table)
                        ->leftJoin('media_assets', 'media_assets.id', '=', "$table.$column")
                        ->whereNotNull("$table.$column")
                        ->whereNull('media_assets.id')
                        ->exists();

                    if ($hasOrphans) {
                        throw new RuntimeException("Resolve orphan references in $table.$column before adding media foreign keys.");
                    }
                }
            }
        }

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('avatar_media_id')->references('id')->on('media_assets')->nullOnDelete();
            $table->foreign('cover_media_id')->references('id')->on('media_assets')->nullOnDelete();
        });

        Schema::table('data_exports', function (Blueprint $table) {
            $table->foreign('file_media_id')->references('id')->on('media_assets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('data_exports', function (Blueprint $table) {
            $table->dropForeign(['file_media_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['cover_media_id']);
            $table->dropForeign(['avatar_media_id']);
        });
    }
};
