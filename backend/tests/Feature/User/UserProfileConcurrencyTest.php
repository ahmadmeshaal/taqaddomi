<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Services\Account\UserProfiles;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserProfileConcurrencyTest extends TestCase
{
    public function test_profile_update_holds_user_lock_against_concurrent_invalidation(): void
    {
        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires isolated InnoDB connections.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $user = User::factory()->create(['auth_version' => 1]);
        config(['database.connections.profile_contender' => DB::connection()->getConfig()]);
        $contender = DB::connection('profile_contender');
        $contender->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $blocked = false;
        DB::listen(function ($event) use ($user, $contender, &$blocked) {
            if ($blocked || ! str_contains(strtolower($event->sql), 'for update') || ! str_contains($event->sql, 'users')) {
                return;
            }
            try {
                $contender->table('users')->where('id', $user->id)->increment('auth_version');
            } catch (QueryException $error) {
                $this->assertSame(1205, $error->errorInfo[1]);
                $blocked = true;
            }
        });
        try {
            app(UserProfiles::class)->update($user, ['bio' => 'Serialized profile change']);
            $this->assertTrue($blocked);
            $this->assertSame('Serialized profile change', $user->refresh()->bio);
        } finally {
            DB::disconnect('profile_contender');
            $user->delete();
        }
    }
}
