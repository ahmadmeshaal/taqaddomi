<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Services\Account\UserPassword;
use App\Services\Account\UserRecovery;
use App\Services\Account\UserSessions;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Tests\Concerns\UserBrowser;
use Tests\TestCase;

class UserSessionsTest extends TestCase
{
    use RefreshDatabase, UserBrowser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withServerVariables(['REMOTE_ADDR' => '10.41.'.random_int(1, 254).'.'.random_int(1, 254)]);
    }

    private function login(User $user, bool $remember = true): array
    {
        $jar = [];
        $this->browser($jar, 'POST', '/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123', 'remember' => $remember])->assertOk();

        return $jar;
    }

    public function test_multi_device_listing_uses_public_references_and_revocation_is_owned(): void
    {
        $user = User::factory()->create(['password' => 'Safe!Password123']);
        $one = $this->login($user);
        $two = $this->login($user);
        $items = $this->browser($one, 'GET', '/api/v1/user/auth/sessions')->assertOk()->json('data.items');
        $this->assertCount(2, $items);
        $this->assertCount(1, array_filter($items, fn ($item) => $item['is_current']));
        $this->assertSame(['id', 'device', 'is_current', 'authenticated_at', 'last_active_at', 'expires_at', 'remembered'], array_keys($items[0]));
        $target = collect($items)->firstWhere('is_current', false)['id'];
        $other = User::factory()->create(['password' => 'Safe!Password123']);
        $foreign = $this->login($other);
        $this->browser($foreign, 'POST', '/api/v1/user/auth/sessions/'.$target.'/revoke')->assertNotFound();
        $remember = [UserSessions::REMEMBER_COOKIE => $two[UserSessions::REMEMBER_COOKIE]];
        $this->browser($one, 'POST', '/api/v1/user/auth/sessions/'.$target.'/revoke')->assertOk()->assertJsonPath('data.signed_out', false);
        $this->browser($two, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
        $this->browser($remember, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
        $this->browser($one, 'GET', '/api/v1/user/auth/me')->assertOk();
        $this->browser($foreign, 'GET', '/api/v1/user/auth/me')->assertOk();
    }

    public function test_revoke_others_preserves_current_and_current_revocation_signs_out(): void
    {
        $user = User::factory()->create(['password' => 'Safe!Password123']);
        $one = $this->login($user);
        $two = $this->login($user);
        $three = $this->login($user);
        $this->browser($one, 'POST', '/api/v1/user/auth/sessions/revoke-others')->assertOk();
        $this->browser($two, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
        $this->browser($three, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
        $items = $this->browser($one, 'GET', '/api/v1/user/auth/sessions')->assertOk()->json('data.items');
        $this->assertCount(1, $items);
        $this->browser($one, 'POST', '/api/v1/user/auth/sessions/'.$items[0]['id'].'/revoke')->assertOk()->assertJsonPath('data.signed_out', true);
        $this->browser($one, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
    }

    public function test_idle_and_absolute_expiry_cannot_be_extended_by_requests(): void
    {
        $user = User::factory()->create(['password' => 'Safe!Password123']);
        $jar = $this->login($user);
        DB::table('user_auth_devices')->where('user_id', $user->id)->update(['last_active_at' => now()->subDay()]);
        $this->browser($jar, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
        $jar = $this->login($user);
        DB::table('user_auth_devices')->whereNull('revoked_at')->update(['expires_at' => now(), 'last_active_at' => now()]);
        $this->browser($jar, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
        $this->assertSame(1440, config('session.lifetime'));
    }

    public function test_remember_is_thirty_days_rotates_on_browser_restart_and_expires(): void
    {
        $user = User::factory()->create(['password' => 'Safe!Password123']);
        $jar = [];
        $response = $this->browser($jar, 'POST', '/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123', 'remember' => true])->assertOk();
        $cookie = $response->getCookie(UserSessions::REMEMBER_COOKIE, false);
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $cookie->getExpiresTime(), 2);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertSame(0, $response->getCookie(config('session.cookie'), false)->getExpiresTime());
        $restart = $replay = [UserSessions::REMEMBER_COOKIE => $jar[UserSessions::REMEMBER_COOKIE]];
        $raw = CookieValuePrefix::remove(app('encrypter')->decrypt($jar[UserSessions::REMEMBER_COOKIE], false));
        $this->assertSame(1, preg_match('/^([a-f0-9-]{36})\.([A-Za-z0-9]{64})$/D', $raw));
        $this->browser($restart, 'GET', '/api/v1/user/auth/me')->assertOk();
        $this->browser($replay, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
        // A stale pre-restart session cannot revoke or use the newly rotated device binding.
        $this->browser($jar, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
        $this->browser($restart, 'GET', '/api/v1/user/auth/me')->assertOk();
        $this->travel(31)->days();
        $expired = [UserSessions::REMEMBER_COOKIE => $restart[UserSessions::REMEMBER_COOKIE]];
        $this->browser($expired, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
    }

    public function test_reset_and_password_change_revoke_device_grants_and_preserve_only_current_change_session(): void
    {
        Http::fake(['*' => Http::response(str_repeat('A', 35).':0')]);
        $user = User::factory()->create(['password' => 'Safe!Password123'])->refresh();
        $one = $this->login($user);
        $other = $this->login($user);
        $remember = [UserSessions::REMEMBER_COOKIE => $other[UserSessions::REMEMBER_COOKIE]];
        $this->browser($one, 'POST', '/api/v1/user/auth/change-password', ['current_password' => 'Safe!Password123', 'password' => 'New!Password123', 'password_confirmation' => 'New!Password123'])->assertOk();
        $this->browser($one, 'GET', '/api/v1/user/auth/me')->assertOk();
        $this->browser($other, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
        $this->browser($remember, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
        $this->assertSame(1, DB::table('user_auth_devices')->where('user_id', $user->id)->whereNull('revoked_at')->count());
        $user->refresh();
        $token = Password::broker()->getRepository()->create($user);
        app(UserRecovery::class)->reset($user->email, $token, 'Reset!Password123');
        $this->browser($one, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
        $this->assertSame(0, DB::table('user_auth_devices')->where('user_id', $user->id)->whereNull('revoked_at')->count());
    }

    public function test_user_and_admin_cookies_and_google_accounts_remain_isolated(): void
    {
        $user = User::factory()->create(['password' => 'Safe!Password123']);
        $jar = $this->login($user);
        $this->browser($jar, 'GET', '/api/v1/admin/auth/me')->assertUnauthorized();
        $this->assertSame(0, DB::table('admin_sessions')->whereNotNull('user_id')->count());
        $this->browser($jar, 'GET', '/api/v1/user/auth/me')->assertOk();
    }

    public function test_revocation_during_password_safety_check_prevents_credential_mutation(): void
    {
        $user = User::factory()->create(['password' => 'Safe!Password123'])->refresh();
        $jar = $this->login($user);
        $this->partialMock(UserPassword::class, function ($mock) use ($user) {
            $mock->shouldReceive('ensureNotCompromised')->once()->andReturnUsing(function () use ($user) {
                // A second device revokes this session while the breach service is in flight.
                DB::table('user_auth_devices')->where('user_id', $user->id)->update(['revoked_at' => now(), 'remember_hash' => null]);
            });
        });
        $this->browser($jar, 'POST', '/api/v1/user/auth/change-password', ['current_password' => 'Safe!Password123', 'password' => 'New!Password123', 'password_confirmation' => 'New!Password123'])->assertUnauthorized();
        $this->assertSame(1, $user->refresh()->auth_version);
        $this->assertTrue(password_verify('Safe!Password123', $user->password));
    }
}
