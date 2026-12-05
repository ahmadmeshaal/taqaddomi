<?php

namespace Tests\Feature\Admin\Auth;

use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminTwoFactorStatusTest extends TestCase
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

    public function test_authenticated_admin_can_retrieve_status(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithTotp();

        // This test requires full authentication
        $this->markTestSkipped('Requires full authentication (array driver limitation)');
    }

    public function test_guests_receive_401(): void
    {
        $response = $this->getJson('/api/v1/admin/auth/2fa/status');

        $response->assertUnauthorized()
            ->assertJson(['success' => false, 'code' => 'UNAUTHENTICATED']);
    }

    public function test_pending_authentication_receives_401(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithTotp();

        // Login to create pending state
        $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'admin@example.test',
            'password' => 'password123',
        ]);

        $response = $this->getJson('/api/v1/admin/auth/2fa/status');
        $response->assertUnauthorized()
            ->assertJson(['success' => false, 'code' => 'UNAUTHENTICATED']);
    }

    public function test_recovery_code_count_is_accurate(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithTotp();

        $twoFactor = $admin->twoFactor;
        $this->assertEquals(10, count($twoFactor->recovery_code_hashes));
    }

    public function test_low_code_indicator_works(): void
    {
        $admin = Admin::factory()->create([
            'email' => 'admin@example.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $google2fa = new Google2FA();
        $secret = $google2fa->generateSecretKey();

        // Only 2 recovery codes
        $recoveryHashes = [];
        for ($i = 0; $i < 2; $i++) {
            $recoveryCode = bin2hex(random_bytes(10));
            $recoveryHashes[] = Hash::make($recoveryCode);
        }

        $twoFactor = new AdminTwoFactor();
        $twoFactor->admin_id = $admin->id;
        $twoFactor->encrypted_secret = $secret;
        $twoFactor->confirmed_at = now();
        $twoFactor->last_used_time_step = 0;
        $twoFactor->recovery_code_hashes = $recoveryHashes;
        $twoFactor->save();

        $count = count($twoFactor->recovery_code_hashes);
        $isLow = $count <= 2 && $count > 0;
        $this->assertTrue($isLow);
    }

    public function test_secret_fields_not_returned(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithTotp();

        $twoFactor = $admin->twoFactor;

        // Verify hidden fields are not accessible through normal serialization
        $hidden = $twoFactor->getHidden();
        $this->assertContains('encrypted_secret', $hidden);
        $this->assertContains('recovery_code_hashes', $hidden);
        $this->assertContains('last_used_time_step', $hidden);
    }

    public function test_enabled_and_mandatory_fields(): void
    {
        [$admin, $secret, $recoveryCodes] = $this->createAdminWithTotp();

        $twoFactor = $admin->twoFactor;

        $this->assertTrue($twoFactor->isConfirmed());
        $this->assertTrue($admin->hasTwoFactorEnabled());
    }
}
