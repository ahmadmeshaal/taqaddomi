<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Notifications\UserAuthLink;
use App\Services\Account\UserRecovery;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UserRecoveryConcurrencyTest extends TestCase
{
    public function test_verification_consumption_blocks_concurrent_account_mutation(): void
    {
        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent InnoDB connections.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        Notification::fake();
        $user = User::factory()->create(['email_verified_at' => null]);
        $service = app(UserRecovery::class);
        $service->sendVerification($user->id);
        $mail = Notification::sent($user, UserAuthLink::class)->first();
        parse_str(parse_url($mail->url, PHP_URL_FRAGMENT), $parameters);
        config(['database.connections.recovery_contender' => DB::connection()->getConfig()]);
        $contender = DB::connection('recovery_contender');
        $contender->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $blocked = false;
        DB::listen(function ($event) use ($contender, $user, &$blocked) {
            if ($blocked || ! str_contains(strtolower($event->sql), 'for update') || ! str_contains($event->sql, 'users')) {
                return;
            }
            try {
                $contender->table('users')->where('id', $user->id)->update(['remember_token' => null]);
            } catch (QueryException $error) {
                $this->assertSame(1205, $error->errorInfo[1]);
                $blocked = true;
            }
        });
        try {
            $service->verify($user->id, $parameters['token']);
            $this->assertTrue($blocked);
            $this->assertNotNull($user->refresh()->email_verified_at);
        } finally {
            DB::disconnect('recovery_contender');
            $user->delete();
        }
    }
}
