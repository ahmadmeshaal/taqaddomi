<?php

namespace Tests\Feature\Admin\Auth;

use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

class AdminLoginTest extends AdminAuthTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('admin-login:test');
    }

    public function test_valid_credentials_create_pending_authentication(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();

        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => $admin->email,
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Two-factor authentication required.',
                'data' => [
                    'authenticated' => false,
                    'two_factor_required' => true,
                    'two_factor_setup_required' => false,
                ],
            ])
            ->assertJsonStructure([
                'data' => ['csrf_token'],
            ]);

        // Verify pending state works by completing 2FA (tested in AdminTwoFactorLoginTest)
        // The response includes a CSRF token which indicates session was created
    }

    public function test_valid_credentials_alone_do_not_authenticate_admin_guard(): void
    {
        [$admin] = $this->createAdminWithTotp();
        $this->adminRequest('GET', 'auth/me', $this->beginLogin($admin))->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_invalid_password_returns_401(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();

        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => $admin->email,
            'password' => 'wrongpassword',
        ]);

        $response->assertUnauthorized()
            ->assertJson(['success' => false, 'message' => 'Invalid credentials.', 'code' => 'INVALID_CREDENTIALS']);
    }

    public function test_unknown_email_returns_generic_401(): void
    {
        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'unknown@example.test',
            'password' => 'password123',
        ]);

        $response->assertUnauthorized()
            ->assertJson(['success' => false, 'message' => 'Invalid credentials.', 'code' => 'INVALID_CREDENTIALS']);
    }

    public function test_inactive_administrator_cannot_authenticate(): void
    {
        $admin = Admin::factory()->create([
            'password' => Hash::make('password123'),
            'is_active' => false,
        ]);

        // Create 2FA for inactive admin
        $google2fa = new Google2FA();
        $secret = $google2fa->generateSecretKey();

        $twoFactor = new AdminTwoFactor();
        $twoFactor->admin_id = $admin->id;
        $twoFactor->encrypted_secret = $secret;
        $twoFactor->confirmed_at = now();
        $twoFactor->last_used_time_step = 0;
        $twoFactor->recovery_code_hashes = [];
        $twoFactor->save();

        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => $admin->email,
            'password' => 'password123',
        ]);

        $response->assertUnauthorized()
            ->assertJson(['success' => false, 'message' => 'Invalid credentials.', 'code' => 'INVALID_CREDENTIALS']);
    }

    public function test_invalid_request_returns_422(): void
    {
        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'not-an-email',
            'password' => '',
        ]);

        $response->assertStatus(422)
            ->assertJson(['success' => false, 'code' => 'VALIDATION_ERROR']);
    }

    public function test_already_authenticated_administrator_receives_409(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->adminRequest('POST', 'auth/login', $session, ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertConflict()->assertJsonPath('code', 'CONFLICT');
    }

    public function test_failed_login_attempts_are_rate_limited(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();

        // Make 5 failed attempts
        for ($i = 0; $i < 5; $i++) {
            $response = $this->postJson('/api/v1/admin/auth/login', [
                'email' => $admin->email,
                'password' => 'wrongpassword',
            ]);
            $response->assertUnauthorized();
        }

        // 6th attempt should be rate limited
        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => $admin->email,
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(429)
            ->assertJson(['success' => false, 'code' => 'TOO_MANY_REQUESTS'])
            ->assertHeader('Retry-After');
    }

    public function test_pending_state_expires_after_five_minutes(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $pending = $this->beginLogin($admin);
        $this->travel(5)->minutes();
        $this->verifyCode($pending, $this->otp($secret))->assertUnauthorized()
            ->assertJsonPath('code', 'AUTHENTICATION_SESSION_EXPIRED');
    }

    public function test_email_normalization_trims_and_lowercases(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();

        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => '  '.strtoupper($admin->email).'  ',
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJson(['success' => true]);
    }

    public function test_password_not_trimmed_or_modified(): void
    {
        $admin = Admin::factory()->create([
            'password' => Hash::make('  password123  '),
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

        // Password with spaces should work as-is
        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => $admin->email,
            'password' => '  password123  ',
        ]);

        $response->assertOk();
    }

    public function test_admin_without_2fa_cannot_login(): void
    {
        $admin = Admin::factory()->create([
            'email' => 'admin_no_2fa@example.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        // No 2FA configured
        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'admin_no_2fa@example.test',
            'password' => 'password123',
        ]);

        $response->assertStatus(403)
            ->assertJson(['success' => false, 'code' => 'TOTP_NOT_CONFIGURED']);
    }
}
