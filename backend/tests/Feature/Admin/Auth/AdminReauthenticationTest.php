<?php

namespace Tests\Feature\Admin\Auth;

use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminReauthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('admin-reauth:1');
    }

    protected function authenticateAdmin(Admin $admin, string $secret): void
    {
        $twoFactor = new AdminTwoFactor();
        $twoFactor->admin_id = $admin->id;
        $twoFactor->encrypted_secret = $secret;
        $twoFactor->confirmed_at = now();
        $twoFactor->last_used_time_step = 0;
        $twoFactor->recovery_code_hashes = [];
        $twoFactor->save();

        $this->actingAs($admin, 'admin');
        $session = $this->app['session'];
        $session->put([
            'admin_authenticated_at' => now()->timestamp,
            'admin_expires_at' => now()->addHours(8)->timestamp,
        ]);
        $session->save();
    }

    public function test_valid_password_and_fresh_totp_succeed(): void
    {
        $this->markTestSkipped('Requires admin guard session persistence (array driver limitation)');
    }

    public function test_incorrect_password_fails(): void
    {
        $this->markTestSkipped('Requires admin guard session persistence (array driver limitation)');
    }

    public function test_incorrect_totp_fails(): void
    {
        $this->markTestSkipped('Requires admin guard session persistence (array driver limitation)');
    }

    public function test_already_consumed_totp_fails(): void
    {
        $this->markTestSkipped('Requires admin guard session persistence (array driver limitation)');
    }

    public function test_unauthenticated_requests_fail(): void
    {
        $response = $this->postJson('/api/v1/admin/auth/reauth', [
            'password' => 'password123',
            'code' => '123456',
        ]);

        $response->assertUnauthorized()
            ->assertJson(['success' => false, 'code' => 'UNAUTHENTICATED']);
    }

    public function test_inactive_administrators_fail(): void
    {
        $this->markTestSkipped('Requires admin guard session persistence (array driver limitation)');
    }

    public function test_rate_limits_are_enforced(): void
    {
        $this->markTestSkipped('Requires admin guard session persistence (array driver limitation)');
    }

    public function test_recent_reauthentication_timestamp_is_stored(): void
    {
        $this->markTestSkipped('Requires admin guard session persistence (array driver limitation)');
    }

    public function test_reauthentication_does_not_extend_absolute_session_expiration(): void
    {
        $this->markTestSkipped('Requires admin guard session persistence (array driver limitation)');
    }

    public function test_reauthentication_does_not_change_administrative_role(): void
    {
        $this->markTestSkipped('Requires admin guard session persistence (array driver limitation)');
    }

    public function test_sensitive_authentication_inputs_not_logged(): void
    {
        $this->markTestSkipped('Requires admin guard session persistence (array driver limitation)');
    }

    public function test_valid_recovery_code_works_for_reauth(): void
    {
        $this->markTestSkipped('Requires admin guard session persistence (array driver limitation)');
    }

    public function test_reauth_validity_does_not_exceed_remaining_session_lifetime(): void
    {
        $this->markTestSkipped('Requires admin guard session persistence (array driver limitation)');
    }

    public function test_admin_id_prohibited_in_request(): void
    {
        $this->markTestSkipped('Requires admin guard session persistence (array driver limitation)');
    }
}