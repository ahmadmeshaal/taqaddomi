<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->pretending()) {
            return;
        }

        DB::transaction(function () {
            $duplicates = DB::table('users')
                ->selectRaw('LOWER(TRIM(username))')
                ->groupByRaw('LOWER(TRIM(username))')
                ->havingRaw('COUNT(*) > 1')
                ->exists();

            if ($duplicates) {
                throw new RuntimeException('Resolve duplicate normalized usernames before backfilling the registry.');
            }

            DB::table('users')->select(['id', 'username'])->lockForUpdate()
                ->chunkById(500, function ($users) {
                    foreach ($users as $user) {
                        $username = strtolower(trim($user->username, ' '));

                        if (! preg_match('/\A[a-z0-9._]{3,24}\z/', $username)) {
                            throw new RuntimeException('Invalid normalized username for user ID '.$user->id.'.');
                        }

                        $record = DB::table('username_registry')
                            ->where('username', $username)
                            ->lockForUpdate()
                            ->first();

                        if ($record === null) {
                            DB::table('username_registry')->insert([
                                'username' => $username,
                                'user_id' => $user->id,
                                'status' => 'active',
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        } elseif ($record->status !== 'active' || (string) $record->user_id !== (string) $user->id || $record->username !== $username) {
                            throw new RuntimeException('Username registry conflict for user ID '.$user->id.'.');
                        }

                        if ($user->username !== $username) {
                            DB::table('users')->where('id', $user->id)->update(['username' => $username]);
                        }
                    }
                });
        });
    }

    public function down(): void
    {
        // Keep normalized usernames and registry ownership when rolling back this data step alone.
    }
};
