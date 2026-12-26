<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Services\Account\UserPassword;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UserAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.'.random_int(1, 254).'.'.random_int(1, 254)]);
    }

    private function payload(array $changes = []): array
    {
        return array_replace(['full_name' => 'User Example', 'username' => 'user.example', 'email' => 'user@example.test',
            'date_of_birth' => now()->subYears(16)->toDateString(), 'password' => 'Safe!Password123', 'password_confirmation' => 'Safe!Password123'], $changes);
    }

    public function test_registration_is_private_and_exposes_only_identity(): void
    {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response(str_repeat('A', 35).':0')]);
        $response = $this->postJson('/api/v1/user/auth/register', $this->payload())->assertCreated();
        $response->assertJsonMissingPath('data.date_of_birth')->assertJsonMissingPath('data.password');
        $user = User::firstOrFail();
        $this->assertSame('private', $user->account_visibility);
        $this->assertStringStartsWith('$argon2id$', $user->password);
        $this->assertTrue(password_verify('Safe!Password123', $user->password));
        $this->postJson('/api/v1/user/auth/register', $this->payload())->assertUnprocessable();
    }

    public function test_validation_age_duplicates_and_compromised_passwords(): void
    {
        Http::fake(['*' => Http::response(substr(strtoupper(sha1('Safe!Password123')), 5).':1')]);
        $this->postJson('/api/v1/user/auth/register', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/user/auth/register', $this->payload(['date_of_birth' => now()->subYears(12)->toDateString(), 'username' => 'bad name', 'password' => 'weak']))->assertUnprocessable()->assertJsonValidationErrors(['date_of_birth', 'username', 'password']);
        User::factory()->create(['username' => 'user.example', 'email' => 'user@example.test']);
        $this->postJson('/api/v1/user/auth/register', $this->payload())->assertUnprocessable()->assertJsonValidationErrors(['email', 'username']);
    }

    public function test_breach_check_fails_closed_and_hashing_preserves_long_passwords(): void
    {
        Http::fake(['*' => Http::response('', 503)]);
        $this->postJson('/api/v1/user/auth/register', $this->payload())->assertStatus(503);
        $this->assertDatabaseCount('users', 0);
        $password = str_repeat('a', 124).'A1!x';
        $hash = app(UserPassword::class)->hash($password);
        $this->assertTrue(app(UserPassword::class)->matches($password, $hash));
        $this->assertFalse(app(UserPassword::class)->matches(substr($password, 0, 127).'y', $hash));
    }

    public function test_breach_check_tls_connection_failure_does_not_create_an_account(): void
    {
        Http::fake(fn () => throw new ConnectionException('TLS verification failed'));

        $this->postJson('/api/v1/user/auth/register', $this->payload())->assertStatus(503);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_login_identity_logout_and_admin_isolation(): void
    {
        $user = User::factory()->create(['username' => 'user.example', 'email' => 'user@example.test', 'password' => 'Safe!Password123']);
        foreach ([$user->email, $user->username] as $identity) {
            $login = $this->postJson('/api/v1/user/auth/login', ['identity' => $identity, 'password' => 'Safe!Password123', 'remember' => true])->assertOk()->assertJsonPath('data.id', $user->id);
            $cookies = [config('session.cookie') => $login->getCookie(config('session.cookie'), false)->getValue()];
            $this->call('GET', '/api/v1/user/auth/me', [], $cookies, [], ['HTTP_ACCEPT' => 'application/json'])->assertOk();
            $this->call('GET', '/api/v1/admin/auth/me', [], $cookies, [], ['HTTP_ACCEPT' => 'application/json'])->assertUnauthorized();
            $this->call('POST', '/api/v1/user/auth/logout', [], $cookies, [], ['HTTP_ACCEPT' => 'application/json'])->assertOk();
            $this->call('GET', '/api/v1/user/auth/me', [], $cookies, [], ['HTTP_ACCEPT' => 'application/json'])->assertUnauthorized();
        }
    }

    public function test_csrf_and_login_throttle(): void
    {
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->postJson('/api/v1/user/auth/login', ['identity' => 'unknown', 'password' => 'Wrong!123'])->assertStatus(419);
    }

    public function test_csrf_handshake_allows_exact_minimum_age_registration(): void
    {
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        Http::fake(['*' => Http::response(str_repeat('A', 35).':0')]);
        $csrf = $this->getJson('/api/v1/user/auth/csrf-token')->assertOk();
        $cookies = [config('session.cookie') => $csrf->getCookie(config('session.cookie'), false)->getValue()];
        $this->call('POST', '/api/v1/user/auth/register', [], $cookies, [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $csrf->json('data.csrf_token')], json_encode($this->payload(['date_of_birth' => now()->subYears(13)->toDateString()])))->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_invalid_credentials_are_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/user/auth/login', ['identity' => 'unknown', 'password' => 'Wrong!123'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/user/auth/login', ['identity' => 'unknown', 'password' => 'Wrong!123'])->assertStatus(429);
    }

    public function test_policy_rejects_each_missing_requirement_and_overlong_passwords(): void
    {
        foreach (['short1!', 'lowercase1!', 'UPPERCASE1!', 'NoNumbers!', 'NoSymbols123', 'Space Only123', str_repeat('a', 125).'A1!x'] as $password) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.2.0.'.random_int(1, 254)]);
            $this->postJson('/api/v1/user/auth/register', $this->payload(['password' => $password, 'password_confirmation' => $password]))->assertUnprocessable()->assertJsonValidationErrors('password');
        }
        $this->postJson('/api/v1/user/auth/register', $this->payload(['password_confirmation' => 'Different!123']))->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_admin_identity_and_stale_user_sessions_are_not_accepted(): void
    {
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin')->getJson('/api/v1/user/auth/me')->assertUnauthorized();
        $user = User::factory()->create(['auth_version' => 3]);
        $this->actingAs($user, 'web')->withSession(['user_auth_version' => 2])->getJson('/api/v1/user/auth/me')->assertForbidden();
    }

    public function test_remember_issuance_serializes_with_account_invalidation(): void
    {
        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires isolated MariaDB row locks.');
        }
        $user = User::factory()->create(['password' => 'Safe!Password123']);
        config(['database.connections.user_auth_contender' => DB::connection()->getConfig()]);
        $contender = DB::connection('user_auth_contender');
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
            $this->postJson('/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123', 'remember' => true])->assertOk();
            $this->assertTrue($blocked);
        } finally {
            DB::disconnect('user_auth_contender');
        }
    }
}
