<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Services\Account\GoogleAccounts;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UserBrowser;
use Tests\TestCase;

class UserGoogleSessionConcurrencyTest extends TestCase
{
    use UserBrowser;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires isolated InnoDB connections.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->withServerVariables(['REMOTE_ADDR' => '10.42.'.random_int(1, 254).'.'.random_int(1, 254)]);
    }

    private function contender(): Connection
    {
        config(['database.connections.u013_contender' => DB::connection()->getConfig()]);
        $connection = DB::connection('u013_contender');
        $connection->statement('SET SESSION innodb_lock_wait_timeout=1');

        return $connection;
    }

    public function test_revocation_serializes_with_account_invalidation_at_the_mutation_boundary(): void
    {
        $user = User::factory()->create(['password' => 'Safe!Password123']);
        $jar = $other = [];
        foreach ([&$jar, &$other] as &$cookies) {
            $this->browser($cookies, 'POST', '/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertOk();
        }
        unset($cookies);
        $contender = $this->contender();
        $blocked = false;
        DB::listen(function (QueryExecuted $query) use ($contender, $user, &$blocked) {
            if ($query->connectionName !== 'tests' || ! str_starts_with($query->sql, 'update `user_auth_devices` set `revoked_at`') || $blocked) {
                return;
            }
            try {
                $contender->table('users')->where('id', $user->id)->update(['auth_version' => 99]);
            } catch (QueryException $exception) {
                $blocked = (int) ($exception->errorInfo[1] ?? 0) === 1205;
            }
        });
        $this->browser($jar, 'POST', '/api/v1/user/auth/sessions/revoke-others')->assertOk();
        $this->assertTrue($blocked, 'Revocation must hold the account lock while writing tombstones.');
        $this->assertSame(1, (int) $user->refresh()->auth_version);
        $this->browser($other, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
        $contender->disconnect();
    }

    public function test_identity_linking_holds_the_user_lock_until_identity_commit(): void
    {
        $user = User::factory()->create(['password' => 'Safe!Password123'])->refresh();
        $jar = [];
        $this->browser($jar, 'POST', '/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertOk();
        $request = app('request');
        $contender = $this->contender();
        $blocked = false;
        DB::listen(function (QueryExecuted $query) use ($contender, $user, &$blocked) {
            if ($query->connectionName !== 'tests' || ! str_starts_with($query->sql, 'insert into `user_identities`') || $blocked) {
                return;
            }
            try {
                $contender->table('users')->where('id', $user->id)->update(['auth_version' => 99]);
            } catch (QueryException $exception) {
                $blocked = (int) ($exception->errorInfo[1] ?? 0) === 1205;
            }
        });
        app(GoogleAccounts::class)->link($request, ['subject' => 'lock-'.$user->id, 'email' => 'lock@gmail.com'],
            ['user_id' => $user->id, 'version' => $user->auth_version, 'device' => $request->session()->get('user_device')]);
        $this->assertTrue($blocked, 'Linking must serialize with password/moderation invalidation.');
        $this->assertDatabaseHas('user_identities', ['user_id' => $user->id, 'provider' => 'google']);
        $contender->disconnect();
    }
}
