<?php

namespace Tests\Feature\Admin\Auth;

use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use App\Services\Admin\TwoFactorService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminMariaDbConcurrencyTest extends TestCase
{
    public function test_verification_serializes_with_replay_and_credential_reset(): void
    {
        $primary = DB::connection();
        if ($primary->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent InnoDB connections on MariaDB to verify row locks.');
        }

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $configuration = $primary->getConfig();
        $configuration['name'] = 'auth_contender';
        config(['database.connections.auth_contender' => $configuration]);
        $contender = DB::connection('auth_contender');
        $contender->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $this->assertNotSame($primary->getPdo(), $contender->getPdo());

        $admin = Admin::factory()->create()->refresh();
        $version = $admin->auth_version;
        $service = app(TwoFactorService::class);
        $fixture = $service->generateEnrollmentData();
        $totp = new Google2FA();
        $code = $totp->getCurrentOtp($fixture['secret']);
        $recoveryCode = $fixture['recovery_codes'][0];

        try {
            AdminTwoFactor::forceCreate([
                'admin_id' => $admin->id, 'encrypted_secret' => $fixture['secret'],
                'confirmed_at' => now(), 'last_used_time_step' => 0,
                'recovery_code_hashes' => $fixture['recovery_hashes'],
            ]);
            foreach ([$recoveryCode, $code] as $credential) {
                $primary->transaction(function () use ($service, $admin, $credential, $version, $contender) {
                    $this->assertTrue($service->verifyWithResult($admin->id, $credential, $version)['verified']);

                    $this->assertLockTimeout(fn () => $contender->transaction(
                        fn () => $contender->table('admin_two_factor')->where('admin_id', $admin->id)->lockForUpdate()->first()
                    ));

                    DB::setDefaultConnection('auth_contender');
                    try {
                        $this->assertLockTimeout(fn () => $service->verifyWithResult($admin->id, $credential, $version));
                    } finally {
                        DB::setDefaultConnection('tests');
                    }
                });

                DB::setDefaultConnection('auth_contender');
                try {
                    $this->assertFalse($service->verifyWithResult($admin->id, $credential, $version)['verified']);
                } finally {
                    DB::setDefaultConnection('tests');
                }
            }

            $primary->transaction(function () use ($service, $admin, $fixture) {
                $service->resetTwoFactor($admin->id, 'new-test-password', $fixture['secret'], 0, $fixture['recovery_hashes']);

                DB::setDefaultConnection('auth_contender');
                try {
                    $this->assertLockTimeout(fn () => $service->verify($admin->id, $fixture['recovery_codes'][1]));
                } finally {
                    DB::setDefaultConnection('tests');
                }
            });

            $this->assertSame($version + 1, $admin->refresh()->auth_version);
            DB::setDefaultConnection('auth_contender');
            $this->assertFalse($service->verifyWithResult($admin->id, $fixture['recovery_codes'][1], $version)['verified']);
            $this->assertTrue($service->verifyWithResult($admin->id, $fixture['recovery_codes'][1], $version + 1)['verified']);
        } finally {
            DB::setDefaultConnection('tests');
            $admin->delete();
            DB::purge('auth_contender');
        }
    }

    private function assertLockTimeout(callable $operation): void
    {
        try {
            $operation();
            $this->fail('The competing transaction acquired a row that should still be locked.');
        } catch (QueryException $exception) {
            $this->assertSame(1205, $exception->errorInfo[1]);
        }
    }
}
