<?php

namespace Tests\Feature\Admin\Auth;

use App\Models\Account\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

class AdminSessionIsolationTest extends AdminAuthTestCase
{

    public function test_administrative_and_regular_sessions_use_separate_encrypted_cookies_and_tables(): void
    {
        $webCookie = config('session.cookie');
        $user = User::factory()->create();
        Route::middleware('web')->get('/test/web-login', function () use ($user) {
            Auth::guard('web')->login($user);

            return response()->noContent();
        });
        Route::middleware('web')->get('/test/web-session', fn () => ['user_id' => Auth::guard('web')->id()]);
        $regular = $this->get('/test/web-login')->assertNoContent();
        [$admin, $secret] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $regularId = $regular->getCookie($webCookie)->getValue();
        $adminId = $this->sessionId($session);
        $session->assertCookieMissing($webCookie);
        $regular->assertCookieMissing(self::ADMIN_COOKIE);

        $this->assertNotSame($session->getCookie(self::ADMIN_COOKIE, false)->getValue(), $adminId);
        $this->assertDatabaseHas('sessions', ['id' => $regularId, 'user_id' => $user->id]);
        $this->assertDatabaseMissing('sessions', ['id' => $adminId]);
        $this->assertDatabaseHas('admin_sessions', ['id' => $adminId, 'user_id' => $admin->id]);
        $this->assertDatabaseMissing('admin_sessions', ['id' => $regularId]);
        $this->adminRequest('GET', 'auth/me', cookies: [self::ADMIN_COOKIE => $adminId])->assertUnauthorized();
        $this->adminRequest('GET', 'auth/me', cookies: [$webCookie => $regular->getCookie($webCookie, false)->getValue()])
            ->assertUnauthorized();
        $this->adminRequest('GET', 'auth/me', $session)->assertOk();
        $this->call('GET', '/test/web-session', cookies: [$webCookie => $regular->getCookie($webCookie, false)->getValue()])
            ->assertOk()->assertJsonPath('user_id', $user->id);
    }

    public function test_password_login_rotates_session_and_csrf_but_remains_pending(): void
    {
        [$admin] = $this->createAdminWithTotp();
        $guest = $this->adminRequest('GET', 'csrf-token')->assertOk();
        $pending = $this->adminRequest('POST', 'auth/login', $guest, ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.authenticated', false);
        $this->assertNotSame($this->sessionId($guest), $this->sessionId($pending));
        $this->assertNotSame($guest->json('data.csrf_token'), $pending->json('data.csrf_token'));
        $this->assertDatabaseMissing('admin_sessions', ['id' => $this->sessionId($guest)]);
        $this->adminRequest('GET', 'auth/me', $pending)->assertUnauthorized();
    }

    public function test_absolute_expiration_is_enforced_even_with_recent_activity(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->travel(8)->hours();
        \Illuminate\Support\Facades\DB::table('admin_sessions')->where('id', $this->sessionId($session))
            ->update(['last_activity' => now()->timestamp]);
        $this->adminRequest('GET', 'auth/me', $session)->assertUnauthorized();
    }

    public function test_idle_expiration_enforced_through_session_handler(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->travel(31)->minutes();
        $this->adminRequest('GET', 'auth/me', $session)->assertUnauthorized();
    }
}
