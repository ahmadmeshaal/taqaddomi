<?php

namespace Tests\Feature\Admin\Administrators;

use App\Models\Admin\AdminInvitation;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class AdministratorLifecycleTest extends AdminAuthTestCase
{
    public function test_deactivation_revokes_sessions_and_invitations_and_reactivation_does_not_restore_them(): void
    {
        Mail::fake();
        [$owner, $ownerSecret, $ownerRecovery] = $this->createAdminWithTotp(['role' => 'super_admin']);
        [$target, $targetSecret] = $this->createAdminWithTotp();
        $ownerLogin = $this->authenticate($owner, $this->otp($ownerSecret));
        $targetLogin = $this->authenticate($target, $this->otp($targetSecret));
        $originalVersion = $target->fresh()->auth_version;
        $this->reauth($ownerLogin, $this->otp($ownerSecret, 1))->assertOk();
        $this->adminRequest('POST', 'admins/'.$target->id.'/deactivate', $ownerLogin,
            ['reason' => 'Administrative duties have ended'])->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertGreaterThan($originalVersion, $target->fresh()->auth_version);
        $this->reauth($ownerLogin, $ownerRecovery[0])->assertOk();
        $this->adminRequest('POST', 'admins/'.$target->id.'/reactivate', $ownerLogin,
            ['reason' => 'Administrative duties are restored'])->assertOk()->assertJsonPath('data.is_active', true);
        $this->adminRequest('GET', 'auth/me', $ownerLogin)->assertOk();
        $this->adminRequest('GET', 'auth/me', $targetLogin)->assertUnauthorized();
    }

    public function test_public_invitation_rejects_expiry_revocation_and_disabled_targets(): void
    {
        [$owner] = $this->createAdminWithTotp(['role' => 'super_admin']);
        [$target] = $this->createAdminWithTotp();
        $target->twoFactor()->delete();
        $token = bin2hex(random_bytes(32));
        $invite = AdminInvitation::forceCreate([
            'admin_id' => $target->id, 'issued_by_admin_id' => $owner->id,
            'purpose' => 'initial_enrollment', 'token_hash' => hash('sha256', $token),
            'auth_version' => $target->fresh()->auth_version, 'recipient_email' => $target->email,
            'expires_at' => now()->subSecond(),
        ]);
        $this->adminRequest('POST', 'auth/enrollment/validate', data: ['token' => $token])->assertUnauthorized();
        $invite->expires_at = now()->addHour();
        $invite->revoked_at = now();
        $invite->save();
        $this->adminRequest('POST', 'auth/enrollment/validate', data: ['token' => $token])->assertUnauthorized();
        $invite->revoked_at = null;
        $invite->save();
        $target->is_active = false;
        $target->save();
        $this->adminRequest('POST', 'auth/enrollment/validate', data: ['token' => $token])->assertUnauthorized();
    }

    public function test_security_reset_is_closed_until_independent_identity_verification_exists(): void
    {
        [$owner, $secret] = $this->createAdminWithTotp(['role' => 'super_admin']);
        [$target] = $this->createAdminWithTotp();
        $login = $this->authenticate($owner, $this->otp($secret));
        $this->reauth($login, $this->otp($secret, 1))->assertOk();
        $before = $target->fresh()->auth_version;
        $this->adminRequest('POST', 'admins/'.$target->id.'/security/reset', $login,
            ['reason' => 'Authenticator device was lost'])->assertStatus(503)
            ->assertJsonPath('code', 'RECOVERY_VERIFICATION_UNAVAILABLE');
        $this->assertSame($before, $target->fresh()->auth_version);
    }

    public function test_invalid_csrf_cannot_deactivate_or_consume_proof(): void
    {
        [$owner, $secret] = $this->createAdminWithTotp(['role' => 'super_admin']);
        [$target] = $this->createAdminWithTotp();
        $login = $this->authenticate($owner, $this->otp($secret));
        $this->reauth($login, $this->otp($secret, 1))->assertOk();
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->call('POST', '/api/v1/admin/admins/'.$target->id.'/deactivate', cookies: [
            self::ADMIN_COOKIE => $login->getCookie(self::ADMIN_COOKIE, false)->getValue(),
        ], server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => 'invalid'])
            ->assertStatus(419)->assertJsonPath('code', 'CSRF_TOKEN_MISMATCH');
        $this->assertTrue($target->fresh()->isActive());
        $this->adminRequest('POST', 'admins/'.$target->id.'/deactivate', $login,
            ['reason' => 'Administrative duties have ended'])->assertOk();
    }
}
