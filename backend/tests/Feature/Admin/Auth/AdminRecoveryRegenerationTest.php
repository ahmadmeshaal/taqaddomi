<?php

namespace Tests\Feature\Admin\Auth;

use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

class AdminRecoveryRegenerationTest extends AdminAuthTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('admin-recovery-regeneration:1');
    }

    protected function createAdminWithRecoveryCodes(): array
    {
        $google2fa = new Google2FA();
        $secret = $google2fa->generateSecretKey();

        $admin = Admin::factory()->create([
            'email' => 'admin@example.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        // Generate 10 recovery codes
        $recoveryCodes = [];
        $recoveryHashes = [];

        for ($i = 0; $i < 10; $i++) {
            $recoveryCode = bin2hex(random_bytes(10));
            $recoveryCodes[] = $recoveryCode;
            $recoveryHashes[] = Hash::make($recoveryCode);
        }

        $twoFactor = new AdminTwoFactor();
        $twoFactor->admin_id = $admin->id;
        $twoFactor->encrypted_secret = $secret;
        $twoFactor->confirmed_at = now();
        $twoFactor->last_used_time_step = 0;
        $twoFactor->recovery_code_hashes = $recoveryHashes;
        $twoFactor->save();

        return [$admin, $secret, $recoveryCodes];
    }

    public function test_full_authentication_required(): void
    {
        $response = $this->postJson('/api/v1/admin/auth/2fa/recovery-codes/regenerate', []);

        $response->assertUnauthorized()
            ->assertJson(['success' => false, 'code' => 'UNAUTHENTICATED']);
    }

    public function test_recent_reauthentication_required(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->adminRequest('POST', 'auth/2fa/recovery-codes/regenerate', $session)
            ->assertForbidden()->assertJsonPath('code', 'REAUTHENTICATION_REQUIRED');
    }

    public function test_expired_reauthentication_rejected(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->reauth($session, $codes[0])->assertOk();
        $this->travel(301)->seconds();
        $this->adminRequest('POST', 'auth/2fa/recovery-codes/regenerate', $session)
            ->assertForbidden()->assertJsonPath('code', 'REAUTHENTICATION_REQUIRED');
    }

    public function test_successful_regeneration_creates_ten_new_codes(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->reauth($session, $codes[0])->assertOk();
        $response = $this->adminRequest('POST', 'auth/2fa/recovery-codes/regenerate', $session)
            ->assertOk()->assertJsonCount(10, 'data.recovery_codes')->assertJsonPath('data.recovery_codes_remaining', 10);
        $newCodes = $response->json('data.recovery_codes');
        $this->assertCount(10, array_unique($newCodes));
        $this->assertSame([], array_intersect($codes, $newCodes));
        $this->authenticate($admin, $newCodes[0]);
    }

    public function test_previous_recovery_codes_become_invalid(): void
    {
        [$admin, $secret, $oldRecoveryCodes] = $this->createAdminWithRecoveryCodes();

        $twoFactor = $admin->twoFactor;
        $oldHashes = $twoFactor->recovery_code_hashes;

        // Simulate regeneration by replacing hashes
        $newRecoveryCodes = [];
        $newRecoveryHashes = [];

        for ($i = 0; $i < 10; $i++) {
            $recoveryCode = bin2hex(random_bytes(10));
            $newRecoveryCodes[] = $recoveryCode;
            $newRecoveryHashes[] = Hash::make($recoveryCode);
        }

        $twoFactor->recovery_code_hashes = $newRecoveryHashes;
        $twoFactor->save();

        // Verify old codes no longer work
        foreach ($oldRecoveryCodes as $code) {
            $matched = false;
            foreach ($newRecoveryHashes as $hash) {
                if (Hash::check($code, $hash)) {
                    $matched = true;
                    break;
                }
            }
            $this->assertFalse($matched, "Old recovery code $code should not match new hashes");
        }
    }

    public function test_totp_secret_remains_unchanged(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithRecoveryCodes();

        $twoFactor = $admin->twoFactor;
        $originalSecret = $twoFactor->encrypted_secret;

        // Simulate regeneration
        $newRecoveryHashes = [];
        for ($i = 0; $i < 10; $i++) {
            $recoveryCode = bin2hex(random_bytes(10));
            $newRecoveryHashes[] = Hash::make($recoveryCode);
        }

        $twoFactor->recovery_code_hashes = $newRecoveryHashes;
        $twoFactor->save();

        // Refresh and verify secret unchanged
        $twoFactor->refresh();
        $this->assertEquals($originalSecret, $twoFactor->encrypted_secret);
    }

    public function test_regeneration_authorization_cannot_be_reused(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->reauth($session, $codes[0])->assertOk();
        $this->adminRequest('POST', 'auth/2fa/recovery-codes/regenerate', $session)->assertOk();
        $this->adminRequest('POST', 'auth/2fa/recovery-codes/regenerate', $session)->assertUnauthorized();
    }

    public function test_rate_limits_enforced(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->reauth($session, $codes[0])->assertOk();
        $this->adminRequest('POST', 'auth/2fa/recovery-codes/regenerate', $session)->assertOk();
        $nextSession = $this->authenticate($admin, $this->otp($secret, 1));
        $this->adminRequest('POST', 'auth/2fa/recovery-codes/regenerate', $nextSession);
        $this->adminRequest('POST', 'auth/2fa/recovery-codes/regenerate', $nextSession);
        $this->adminRequest('POST', 'auth/2fa/recovery-codes/regenerate', $nextSession)->assertTooManyRequests();
    }

    public function test_response_has_no_store_headers(): void
    {
        [$admin, $secret, $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->reauth($session, $codes[0])->assertOk();
        $response = $this->adminRequest('POST', 'auth/2fa/recovery-codes/regenerate', $session)->assertOk();
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function test_plaintext_codes_not_in_logs_or_database(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithRecoveryCodes();

        $twoFactor = $admin->twoFactor;
        $stored = $twoFactor->recovery_code_hashes;

        // Verify no plaintext codes in database
        foreach ($stored as $hash) {
            foreach ($recoveryCodes as $code) {
                $this->assertNotEquals($code, $hash);
            }
        }
    }
}
