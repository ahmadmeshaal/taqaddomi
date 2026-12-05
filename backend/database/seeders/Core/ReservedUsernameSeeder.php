<?php

namespace Database\Seeders\Core;

use App\Models\Account\User;
use App\Models\Account\UsernameRegistry;
use Illuminate\Database\Seeder;

class ReservedUsernameSeeder extends Seeder
{
    public function run(): void
    {
        foreach (explode(' ', 'admin administrator super_admin superadmin root support taqaddomi system api login logout register settings dashboard moderation security help official') as $username) {
            $record = UsernameRegistry::find($username);
            if (User::where('username', $username)->exists() || ($record && $record->status !== 'blocked')) {
                $this->command?->warn("Preserved existing username or reservation: {$username}");

                continue;
            }
            UsernameRegistry::unguarded(fn () => UsernameRegistry::firstOrCreate(['username' => $username], ['status' => 'blocked']));
        }
    }
}
