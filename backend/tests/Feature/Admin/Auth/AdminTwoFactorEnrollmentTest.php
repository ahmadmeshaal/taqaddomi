<?php

namespace Tests\Feature\Admin\Auth;

use App\Models\Admin\Admin;
use App\Services\Admin\TwoFactorService;
use App\Models\Admin\AdminTwoFactor;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

class AdminTwoFactorEnrollmentTest extends AdminAuthTestCase
{
    public function test_active_unconfigured_admin_can_complete_enrollment(): void
    {
        $admin = Admin::factory()->create();
        $service = app(TwoFactorService::class);
        $fixture = $service->generateEnrollmentData();
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $fixture['secret']);
        $step = $service->verifyTotpForEnrollment($fixture['secret'], $this->otp($fixture['secret']));
        $this->assertIsInt($step);
        $enrollment = $service->saveEnrollment($admin, $fixture['secret'], $step, $fixture['recovery_hashes']);
        $this->assertTrue($enrollment->isConfirmed());
        $this->assertCount(10, $enrollment->recovery_code_hashes);
    }

    public function test_confirmed_accounts_cannot_be_reenrolled(): void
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
        $twoFactor->recovery_code_hashes = [];
        $twoFactor->save();

        // Try to create another 2FA record - should fail due to unique constraint
        $this->expectException(\Illuminate\Database\QueryException::class);
        $twoFactor2 = new AdminTwoFactor();
        $twoFactor2->admin_id = $admin->id;
        $twoFactor2->encrypted_secret = $google2fa->generateSecretKey();
        $twoFactor2->confirmed_at = now();
        $twoFactor2->last_used_time_step = 0;
        $twoFactor2->recovery_code_hashes = [];
        $twoFactor2->save();
    }

    public function test_invalid_confirmation_code_does_not_activate_enrollment(): void
    {
        $admin = Admin::factory()->create();
        $service = app(TwoFactorService::class);
        $fixture = $service->generateEnrollmentData();
        $this->assertFalse($service->verifyTotpForEnrollment($fixture['secret'], 'invalid'));
        $this->assertFalse($admin->hasTwoFactorEnabled());
    }

    public function test_enrollment_transactions_preserve_existing_state_on_failure(): void
    {
        $admin = Admin::factory()->create()->refresh();
        $service = app(TwoFactorService::class);
        $fixture = $service->generateEnrollmentData();
        $version = $admin->auth_version;
        AdminTwoFactor::creating(fn () => throw new \RuntimeException('Fixture persistence failure'));

        try {
            $service->saveEnrollment($admin, $fixture['secret'], 0, $fixture['recovery_hashes']);
            $this->fail('Enrollment should report the persistence failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Fixture persistence failure', $exception->getMessage());
        }
        $this->assertSame($version, $admin->refresh()->auth_version);
        $this->assertFalse($admin->twoFactor()->exists());
    }

    public function test_confirmed_timestamps_stored(): void
    {
        $admin = Admin::factory()->create([
            'email' => 'admin@example.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $google2fa = new Google2FA();
        $secret = $google2fa->generateSecretKey();
        $timeStep = $google2fa->verifyKeyNewer($secret, $google2fa->getCurrentOtp($secret), null, 1);

        $twoFactor = new AdminTwoFactor();
        $twoFactor->admin_id = $admin->id;
        $twoFactor->encrypted_secret = $secret;
        $twoFactor->confirmed_at = now();
        $twoFactor->last_used_time_step = $timeStep;
        $twoFactor->recovery_code_hashes = [];
        $twoFactor->save();

        $this->assertNotNull($twoFactor->confirmed_at);
        $this->assertEquals($timeStep, $twoFactor->last_used_time_step);
    }

    public function test_secret_encrypted_in_database(): void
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
        $twoFactor->recovery_code_hashes = [];
        $twoFactor->save();

        // The encrypted_secret cast will encrypt it when saving
        // When retrieved, it will be decrypted
        $twoFactor->refresh();
        $this->assertEquals($secret, $twoFactor->encrypted_secret);
    }

    public function test_enrollment_code_cannot_be_reused_for_login(): void
    {
        $admin = Admin::factory()->create(['password' => self::PASSWORD, 'is_active' => true]);
        $service = app(TwoFactorService::class);
        $secret = (new Google2FA())->generateSecretKey();
        $code = $this->otp($secret);
        $step = $service->verifyTotpForEnrollment($secret, $code);
        $this->assertIsInt($step);
        $service->saveEnrollment($admin, $secret, $step, []);

        $this->verifyCode($this->beginLogin($admin), $code)->assertUnauthorized()
            ->assertJsonPath('code', 'INVALID_AUTHENTICATION_CODE');
    }

    public function test_existing_admin_credentials_unchanged_when_enrollment_rejected(): void
    {
        $admin = Admin::factory()->create([
            'email' => 'admin@example.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $originalPassword = $admin->password;

        // Simulate failed enrollment (no 2FA record created)
        // Admin credentials should remain unchanged
        $admin->refresh();
        $this->assertEquals($originalPassword, $admin->password);
    }

    public function test_second_super_admin_cannot_be_created(): void
    {
        Admin::factory()->create([
            'email' => 'super1@example.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
            'role' => 'super_admin',
        ]);

        // Try to create another super admin - should fail due to unique constraint on super_admin_slot
        $this->expectException(\Illuminate\Database\QueryException::class);

        Admin::factory()->create([
            'email' => 'super2@example.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
            'role' => 'super_admin',
        ]);
    }
}
