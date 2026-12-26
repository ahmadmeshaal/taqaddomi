<?php

namespace Tests\Feature\Admin\Auth;

class AdminLogoutTest extends AdminAuthTestCase
{

    public function test_logout_destroys_current_session_and_rotates_csrf(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->reauth($session, $codes[0])->assertOk();
        $this->adminRequest('GET', 'auth/me', $session)->assertOk()
            ->assertJsonPath('data.session.reauthenticated_at', now()->timestamp);

        $logout = $this->adminRequest('POST', 'auth/logout', $session)->assertOk()
            ->assertJsonPath('data.authenticated', false);
        $this->assertNotSame($this->sessionId($session), $this->sessionId($logout));
        $this->assertDatabaseMissing('admin_sessions', ['id' => $this->sessionId($session)]);
        $this->adminRequest('GET', 'auth/me', $session)->assertUnauthorized();
        $this->adminRequest('GET', 'auth/me', $logout)->assertUnauthorized();
        $this->verifyCode($logout, $codes[1])->assertUnauthorized()->assertJsonPath('code', 'AUTHENTICATION_SESSION_EXPIRED');
        $token = $this->adminRequest('GET', 'csrf-token', $logout)->assertOk()->json('data.csrf_token');
        $this->assertIsString($token);
        $this->assertNotSame($session->json('data.csrf_token'), $token);
    }

    public function test_logout_preserves_other_admin_and_regular_sessions(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $first = $this->authenticate($admin, $this->otp($secret));
        $second = $this->authenticate($admin, $codes[0]);
        $regular = $this->get('/', ['Accept' => 'text/html'])->assertRedirect('/login')->getCookie(config('session.cookie'))->getValue();

        $this->adminRequest('POST', 'auth/logout', $first)->assertOk();
        $this->adminRequest('GET', 'auth/me', $second)->assertOk()->assertJsonPath('data.admin.id', $admin->id);
        $this->assertDatabaseHas('sessions', ['id' => $regular]);
    }
}
