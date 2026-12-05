<?php

namespace Tests\Feature\Admin\Auth;

class AdminReauthenticationTest extends AdminAuthTestCase
{

    public function test_valid_password_and_fresh_totp_succeed_without_extending_session_or_changing_role(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $codes[0]);
        $before = $this->adminRequest('GET', 'auth/me', $session)->assertOk();

        $this->reauth($session, $this->otp($secret))->assertOk()
            ->assertJsonPath('data.valid_for_seconds', 300);
        $this->adminRequest('GET', 'auth/me', $session)->assertOk()
            ->assertJsonPath('data.admin.role', $before->json('data.admin.role'))
            ->assertJsonPath('data.session.expires_at', $before->json('data.session.expires_at'))
            ->assertJsonPath('data.session.reauthenticated_at', now()->timestamp);
    }

    public function test_incorrect_password_does_not_consume_the_second_factor(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->reauth($session, $codes[0], 'incorrect-password')->assertUnauthorized()
            ->assertJsonPath('code', 'REAUTHENTICATION_FAILED');
        $this->reauth($session, $codes[0])->assertOk()->assertJsonPath('data.reauthenticated', true);
    }

    public function test_incorrect_and_consumed_totp_fail(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $code = $this->otp($secret);
        $session = $this->authenticate($admin, $code);
        $invalid = $code === '123456' ? '123457' : '123456';
        foreach ([$invalid, $code] as $candidate) {
            $this->reauth($session, $candidate)->assertUnauthorized()->assertJsonPath('code', 'REAUTHENTICATION_FAILED');
        }
    }

    public function test_unauthenticated_and_inactive_administrators_fail(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $this->adminRequest('POST', 'auth/reauth', data: ['password' => self::PASSWORD, 'code' => $this->otp($secret)])
            ->assertUnauthorized();
        $session = $this->authenticate($admin, $this->otp($secret));
        $admin->forceFill(['is_active' => false])->save();
        $this->reauth($session, $codes[0])->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_rate_limits_are_enforced(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->reauth($session, $codes[0], 'incorrect-password')->assertUnauthorized();
        }
        $this->reauth($session, $codes[0])->assertTooManyRequests()->assertHeader('Retry-After');
    }

    public function test_reauth_validity_does_not_exceed_remaining_session_lifetime(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->travel(479)->minutes();
        \Illuminate\Support\Facades\DB::table('admin_sessions')->where('id', $this->sessionId($session))
            ->update(['last_activity' => now()->timestamp]);
        $this->reauth($session, $codes[0])->assertOk()->assertJsonPath('data.valid_for_seconds', 60);
    }

    public function test_sensitive_authentication_inputs_are_absent_from_security_events(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->reauth($session, $codes[0], 'incorrect-password')->assertUnauthorized();
        $this->reauth($session, $codes[0])->assertOk();
        $events = $admin->securityEvents()->get()->toJson();
        $this->assertStringContainsString('admin_reauth_failed', $events);
        $this->assertStringContainsString('admin_reauth_success', $events);
        foreach ([self::PASSWORD, 'incorrect-password', $codes[0]] as $credential) {
            $this->assertStringNotContainsString($credential, $events);
        }
    }

    public function test_admin_id_prohibited_in_request(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->adminRequest('POST', 'auth/reauth', $session, [
            'admin_id' => $admin->id, 'password' => self::PASSWORD, 'code' => $codes[0],
        ])->assertUnprocessable()->assertJsonValidationErrors('admin_id');
    }
}
