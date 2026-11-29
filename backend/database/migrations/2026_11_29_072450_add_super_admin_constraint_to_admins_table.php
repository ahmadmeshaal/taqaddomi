
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            $table->unsignedTinyInteger('super_admin_slot')
                ->nullable()
                ->virtualAs(
                    "CASE WHEN role = 'super_admin' THEN 1 ELSE NULL END"
                )
                ->unique();
        });
    }

    public function down(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            $table->dropUnique(['super_admin_slot']);
            $table->dropColumn('super_admin_slot');
        });
    }
};
