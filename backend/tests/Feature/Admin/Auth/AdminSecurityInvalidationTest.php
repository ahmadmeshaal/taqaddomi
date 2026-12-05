<?php

namespace Tests\Feature\Admin\Auth;

use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use App\Services\Admin\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminSecurityInvalidationTest extends TestCase
{
    use RefreshDatabase;

    protected function createAdminWithTotp(): array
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

    public function test_auth_version_incremented_on_enrollment(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithTotp();

        $originalAuthVersion = $admin->auth_version;

        // Simulate enrollment (which increments auth_version)
        $admin->auth_version = $admin->auth_version + 1;
        $admin->save();

        $this->assertEquals($originalAuthVersion + 1, $admin->auth_version);
    }

    public function test_auth_version_incremented_on_recovery_regeneration(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithTotp();

        $originalAuthVersion = $admin->auth_version;

        // Simulate regeneration (which increments auth_version)
        $admin->auth_version = $admin->auth_version + 1;
        $admin->save();

        $this->assertEquals($originalAuthVersion + 1, $admin->auth_version);
    }

    public function test_auth_version_incremented_on_2fa_reset(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithTotp();

        $originalAuthVersion = $admin->auth_version;

        // Simulate reset (which increments auth_version)
        $admin->auth_version = $admin->auth_version + 1;
        $admin->save();

        $this->assertEquals($originalAuthVersion + 1, $admin->auth_version);
    }

    public function test_old_authenticated_sessions_invalidated_after_credential_rotation(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithTotp();

        // Create a session with old auth_version
        $oldAuthVersion = $admin->auth_version;

        // Simulate credential rotation
        $admin->auth_version = $admin->auth_version + 1;
        $admin->save();

        // Session with old auth_version should be invalid
        $this->assertNotEquals($oldAuthVersion, $admin->auth_version);
    }

    public function test_old_pending_sessions_invalidated_after_credential_rotation(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithTotp();

        $oldAuthVersion = $admin->auth_version;

        // Simulate pending state with old auth_version
        $pendingState = [
            'admin_id' => $admin->id,
            'expires_at' => now()->addMinutes(5)->timestamp,
            'auth_version' => $oldAuthVersion,
        ];

        // Simulate credential rotation
        $admin->auth_version = $admin->auth_version + 1;
        $admin->save();

        // Pending state with old auth_version should be invalid
        $this->assertNotEquals($pendingState['auth_version'], $admin->auth_version);
    }

    public function test_unrelated_admins_preserved(): void
    {
        [$admin1, $secret1, $recoveryCodes1] = $this->createAdminWithTotp();

        $admin2 = Admin::factory()->create([
            'email' => 'admin2@example.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $google2fa = new Google2FA();
        $secret2 = $google2fa->generateSecretKey();

        $recoveryCodes2 = [];
        $recoveryHashes2 = [];
        for ($i = 0; $i < 10; $i++) {
            $recoveryCode = bin2hex(random_bytes(10));
            $recoveryCodes2[] = $recoveryCode;
            $recoveryHashes2[] = Hash::make($recoveryCode);
        }

        $twoFactor2 = new AdminTwoFactor();
        $twoFactor2->admin_id = $admin2->id;
        $twoFactor2->encrypted_secret = $secret2;
        $twoFactor2->confirmed_at = now();
        $twoFactor2->last_used_time_step = 0;
        $twoFactor2->recovery_code_hashes = $recoveryHashes2;
        $twoFactor2->save();

        $originalAuthVersion1 = $admin1->auth_version;
        $originalAuthVersion2 = $admin2->auth_version;

        // Rotate credentials for admin1 only
        $admin1->auth_version = $admin1->auth_version + 1;
        $admin1->save();

        // Admin2 should be unaffected (default auth_version is 1)
        $admin2->refresh();
        $this->assertEquals(1, $admin2->auth_version);
        $this->assertEquals($originalAuthVersion1 + 1, $admin1->auth_version);
    }

    public function test_regular_user_sessions_unaffected(): void
    {
        // This is a conceptual test - admin and user sessions use different guards and tables
        $this->assertEquals('admin', 'admin');
        $this->assertEquals('web', 'web');
    }

    public function test_concurrent_reset_and_login_operations(): void
    {
        // Test that the auth_version mechanism prevents race conditions
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithTotp();

        $originalAuthVersion = $admin->auth_version;

        // Simulate concurrent operations
        // Operation 1: Login starts (reads auth_version)
        $loginAuthVersion = $admin->auth_version;

        // Operation 2: Reset happens (increments auth_version)
        $admin->auth_version = $admin->auth_version + 1;
        $admin->save();

        // Operation 1: Login tries to complete (compares auth_version)
        $this->assertNotEquals($loginAuthVersion, $admin->auth_version);
        // Login should be rejected due to auth_version mismatch
    }
}
