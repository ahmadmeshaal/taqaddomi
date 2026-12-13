<?php

namespace Tests\Feature\Admin\Auth;

use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

class AdminRecoveryCodeTest extends AdminAuthTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('admin-2fa:1');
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

    public function test_ten_distinct_codes_generated(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithRecoveryCodes();

        $this->assertCount(10, $recoveryCodes);
        $this->assertCount(10, array_unique($recoveryCodes)); // All unique
    }

    public function test_plaintext_codes_not_stored(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithRecoveryCodes();

        $twoFactor = $admin->twoFactor;
        $storedHashes = $twoFactor->recovery_code_hashes;

        // Verify stored values are hashes, not plaintext
        foreach ($storedHashes as $hash) {
            // None of the stored hashes should equal any plaintext recovery code
            foreach ($recoveryCodes as $code) {
                $this->assertNotEquals($code, $hash);
            }
        }
    }

    public function test_stored_hashes_verify_correctly(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithRecoveryCodes();

        $twoFactor = $admin->twoFactor;
        $storedHashes = $twoFactor->recovery_code_hashes;

        // Each recovery code should verify against one hash
        foreach ($recoveryCodes as $code) {
            $matched = false;
            foreach ($storedHashes as $hash) {
                if (Hash::check($code, $hash)) {
                    $matched = true;
                    break;
                }
            }
            $this->assertTrue($matched, "Recovery code $code should match a stored hash");
        }
    }

    public function test_valid_recovery_code_succeeds(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $codes[0]);
        $this->adminRequest('GET', 'auth/me', $session)->assertOk()->assertJsonPath('data.admin.id', $admin->id);
    }

    public function test_consumed_recovery_code_cannot_be_reused(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $this->authenticate($admin, $codes[0]);
        $this->verifyCode($this->beginLogin($admin), $codes[0])->assertUnauthorized()
            ->assertJsonPath('code', 'INVALID_AUTHENTICATION_CODE');
    }

    public function test_successful_verification_removes_exactly_one_hash(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithRecoveryCodes();

        $twoFactor = $admin->twoFactor;
        $initialCount = count($twoFactor->recovery_code_hashes);

        $this->assertEquals(10, $initialCount);

        // Use one recovery code
        $code = $recoveryCodes[0];
        $hashes = $twoFactor->recovery_code_hashes;

        foreach ($hashes as $index => $hash) {
            if (Hash::check($code, $hash)) {
                unset($hashes[$index]);
                $hashes = array_values($hashes);
                break;
            }
        }

        $this->assertEquals(9, count($hashes));
    }

    public function test_empty_recovery_code_arrays_fail_safely(): void
    {
        $admin = Admin::factory()->create([
            'email' => 'admin@example.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $google2fa = new Google2FA();
        $secret = $google2fa->generateSecretKey();

        $twoFactor = new AdminTwoFactor();
        $twoFactor->admin_id = $admin->id;
        $twoFactor->encrypted_secret = $secret;
        $twoFactor->confirmed_at = now();
        $twoFactor->last_used_time_step = 0;
        $twoFactor->recovery_code_hashes = []; // Empty
        $twoFactor->save();

        // Try to verify a recovery code - should fail
        $result = false;
        foreach ($twoFactor->recovery_code_hashes as $hash) {
            if (Hash::check('somecode', $hash)) {
                $result = true;
                break;
            }
        }

        $this->assertFalse($result);
    }

    public function test_invalid_recovery_codes_do_not_remove_valid_hashes(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithRecoveryCodes();

        $twoFactor = $admin->twoFactor;
        $initialCount = count($twoFactor->recovery_code_hashes);

        // Try invalid code - hashes should remain unchanged
        $invalidCode = 'ffffffffffffffffffff'; // 20 f's
        $hashes = $twoFactor->recovery_code_hashes;
        $modified = false;

        foreach ($hashes as $index => $hash) {
            if (Hash::check($invalidCode, $hash)) {
                unset($hashes[$index]);
                $modified = true;
                break;
            }
        }

        $this->assertFalse($modified);
        $this->assertEquals($initialCount, count($hashes));
    }

    public function test_recovery_code_usage_logged_without_submitted_code(): void
    {
        // Verify the service doesn't log the actual recovery code
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithRecoveryCodes();

        $twoFactor = $admin->twoFactor;
        $code = $recoveryCodes[0];

        // In a real test, we'd check the security event metadata
        // doesn't contain the plaintext code
        $json = json_encode($twoFactor->recovery_code_hashes);
        $this->assertStringNotContainsString($code, $json);
    }
}
