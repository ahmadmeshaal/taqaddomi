<?php

namespace Tests\Feature\Admin\Auth;

class AdminTwoFactorLoginTest extends AdminAuthTestCase
{

    public function test_correct_totp_completes_authentication(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $pending = $this->beginLogin($admin);
        $session = $this->verifyCode($pending, $this->otp($secret))
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('data.authenticated', true);

        $this->assertNotSame($this->sessionId($pending), $this->sessionId($session));
        $this->adminRequest('GET', 'auth/me', $session)->assertOk()->assertJsonPath('data.admin.id', $admin->id);
    }

    public function test_incorrect_totp_does_not_authenticate(): void
    {
        [$admin] = $this->createAdminWithTotp();
        $this->verifyCode($this->beginLogin($admin), str_repeat('0', 20))
            ->assertUnauthorized()->assertJsonPath('code', 'INVALID_AUTHENTICATION_CODE');
    }

    public function test_expired_pending_state_cannot_complete_authentication(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $pending = $this->beginLogin($admin);
        $this->travel(5)->minutes();
        $this->verifyCode($pending, $this->otp($secret))
            ->assertUnauthorized()->assertJsonPath('code', 'AUTHENTICATION_SESSION_EXPIRED');
    }

    public function test_unconfirmed_enrollment_cannot_complete_authentication(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $admin->twoFactor()->update(['confirmed_at' => null]);
        $response = $this->adminRequest('POST', 'auth/login', data: ['email' => $admin->email, 'password' => self::PASSWORD]);
        $response->assertForbidden()->assertJsonPath('code', 'TOTP_NOT_CONFIGURED');
        $this->verifyCode($response, $this->otp($secret))->assertUnauthorized();
    }

    public function test_inactive_administrator_cannot_complete_authentication(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $pending = $this->beginLogin($admin);
        $admin->forceFill(['is_active' => false])->save();
        $this->verifyCode($pending, $this->otp($secret))->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_valid_recovery_code_works(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $codes[0]);
        $this->adminRequest('GET', 'auth/me', $session)->assertOk()->assertJsonPath('data.admin.id', $admin->id);
        $this->assertCount(9, $admin->twoFactor()->firstOrFail()->recovery_code_hashes);
    }

    public function test_consumed_recovery_code_cannot_be_reused(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $first = $this->authenticate($admin, $codes[0]);
        $second = $this->authenticate($admin, $codes[1]);
        $this->assertNotSame($this->sessionId($first), $this->sessionId($second));

        $this->reauth($second, $codes[0])->assertUnauthorized()->assertJsonPath('code', 'REAUTHENTICATION_FAILED');
        $this->verifyCode($this->beginLogin($admin), $codes[0])
            ->assertUnauthorized()->assertJsonPath('code', 'INVALID_AUTHENTICATION_CODE');
    }

    public function test_previously_accepted_totp_time_step_cannot_be_reused(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $code = $this->otp($secret);
        $first = $this->authenticate($admin, $code);
        $second = $this->authenticate($admin, $codes[0]);
        $this->assertNotSame($this->sessionId($first), $this->sessionId($second));

        $this->reauth($second, $code)->assertUnauthorized()->assertJsonPath('code', 'REAUTHENTICATION_FAILED');
        $this->verifyCode($this->beginLogin($admin), $code)
            ->assertUnauthorized()->assertJsonPath('code', 'INVALID_AUTHENTICATION_CODE');
    }

    public function test_session_regeneration_occurs_on_successful_2fa(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $pending = $this->beginLogin($admin);
        $session = $this->verifyCode($pending, $this->otp($secret))->assertOk();
        $this->assertDatabaseMissing('admin_sessions', ['id' => $this->sessionId($pending)]);
        $this->assertDatabaseHas('admin_sessions', ['id' => $this->sessionId($session), 'user_id' => $admin->id]);
        $this->assertNotSame($pending->json('data.csrf_token'), $session->json('data.csrf_token'));
    }

    public function test_2fa_rate_limiting_works(): void
    {
        [$admin] = $this->createAdminWithTotp();
        $pending = $this->beginLogin($admin);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->verifyCode($pending, str_repeat('0', 20))->assertUnauthorized();
        }
        $this->verifyCode($pending, str_repeat('0', 20))->assertTooManyRequests()->assertJsonPath('code', 'TOO_MANY_REQUESTS');
    }

    public function test_last_login_at_updated_on_successful_authentication(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $this->assertNull($admin->last_login_at);
        $this->authenticate($admin, $this->otp($secret));
        $this->assertSame(now()->timestamp, $admin->refresh()->last_login_at->timestamp);
    }
}
