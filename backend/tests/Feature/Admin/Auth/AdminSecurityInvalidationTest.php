<?php

namespace Tests\Feature\Admin\Auth;

use App\Models\Admin\Admin;
use App\Services\Admin\TwoFactorService;
use Illuminate\Support\Facades\Hash;

class AdminSecurityInvalidationTest extends AdminAuthTestCase
{

    public function test_enrollment_increments_auth_version(): void
    {
        $admin = Admin::factory()->create(['is_active' => true])->refresh();
        $previousVersion = $admin->auth_version;
        $service = app(TwoFactorService::class);
        $enrollment = $service->generateEnrollmentData();
        $step = $service->verifyTotpForEnrollment($enrollment['secret'], $this->otp($enrollment['secret']));
        $this->assertIsInt($step);
        $service->saveEnrollment($admin, $enrollment['secret'], $step, $enrollment['recovery_hashes']);
        $this->assertSame($previousVersion + 1, $admin->refresh()->auth_version);
    }

    public function test_recovery_rotation_invalidates_existing_authenticated_and_pending_sessions(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $pending = $this->beginLogin($admin);
        $version = $admin->refresh()->auth_version;

        $this->reauth($session, $codes[0])->assertOk();
        $this->adminRequest('POST', 'auth/2fa/recovery-codes/regenerate', $session)->assertOk();
        $this->assertSame($version + 1, $admin->refresh()->auth_version);
        $this->adminRequest('GET', 'auth/me', $session)->assertUnauthorized();
        $this->verifyCode($pending, $codes[1])->assertUnauthorized()->assertJsonPath('code', 'AUTHENTICATION_SESSION_INVALIDATED');
    }

    public function test_credential_reset_invalidates_only_the_target_administrators_sessions(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $pending = $this->beginLogin($admin);
        [$other, , $otherCodes] = $this->createAdminWithTotp();
        $otherSession = $this->authenticate($other, $otherCodes[0]);
        $web = $this->get('/', ['Accept' => 'text/html'])->assertRedirect('/login')->getCookie(config('session.cookie'))->getValue();

        $version = $admin->refresh()->auth_version;
        $service = app(TwoFactorService::class);
        $replacement = $service->generateEnrollmentData();
        $newPassword = 'new-test-password';
        $service->resetTwoFactor($admin->id, $newPassword, $replacement['secret'], 0, $replacement['recovery_hashes']);

        $this->assertSame($version + 1, $admin->refresh()->auth_version);
        $this->assertTrue(Hash::check($newPassword, $admin->password));
        $this->assertSame($replacement['secret'], $admin->twoFactor()->firstOrFail()->encrypted_secret);
        $this->adminRequest('GET', 'auth/me', $session)->assertUnauthorized();
        $this->verifyCode($pending, $codes[0])->assertUnauthorized()->assertJsonPath('code', 'AUTHENTICATION_SESSION_INVALIDATED');
        $this->adminRequest('POST', 'auth/login', data: ['email' => $admin->email, 'password' => self::PASSWORD])->assertUnauthorized();
        $fresh = $this->adminRequest('POST', 'auth/login', data: ['email' => $admin->email, 'password' => $newPassword])->assertOk();
        $this->verifyCode($fresh, $replacement['recovery_codes'][0])->assertOk();
        $this->adminRequest('GET', 'auth/me', $otherSession)->assertOk()->assertJsonPath('data.admin.id', $other->id);
        $this->assertDatabaseHas('sessions', ['id' => $web]);
    }
}
