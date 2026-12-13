<?php

namespace Tests\Feature\Admin\Auth;

use App\Models\Admin\Admin;
use App\Models\Account\User;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

class AdminMeTest extends AdminAuthTestCase
{
    public function test_unauthenticated_requests_return_401(): void
    {
        $response = $this->getJson('/api/v1/admin/auth/me');
        $response->assertUnauthorized()
            ->assertJson(['success' => false, 'code' => 'UNAUTHENTICATED']);
    }

    public function test_pending_authentication_returns_401(): void
    {
        [$admin] = $this->createAdminWithTotp();
        $this->adminRequest('GET', 'auth/me', $this->beginLogin($admin))->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_fully_authenticated_admin_receives_safe_data(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $this->adminRequest('GET', 'auth/me', $this->authenticate($admin, $this->otp($secret)))
            ->assertOk()->assertJsonPath('data.admin.id', $admin->id);
    }

    public function test_fully_authenticated_super_admin_receives_safe_data(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $this->adminRequest('GET', 'auth/me', $this->authenticate($admin, $this->otp($secret)))
            ->assertOk()->assertJsonPath('data.admin.role', 'super_admin');
    }

    public function test_sensitive_attributes_not_serialized(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $response = $this->adminRequest('GET', 'auth/me', $this->authenticate($admin, $this->otp($secret)))->assertOk();
        $this->assertEqualsCanonicalizing(
            ['id', 'full_name', 'username', 'email', 'role', 'is_active', 'last_login_at'],
            array_keys($response->json('data.admin')),
        );
    }

    public function test_inactive_administrators_are_denied(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $admin->forceFill(['is_active' => false])->save();
        $this->adminRequest('GET', 'auth/me', $session)->assertUnauthorized();
    }

    public function test_expired_sessions_are_denied(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        $this->travel(31)->minutes();
        $this->adminRequest('GET', 'auth/me', $session)->assertUnauthorized();
    }

    public function test_session_missing_authentication_timestamps_denied(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $this->otp($secret));
        \Illuminate\Support\Facades\Route::middleware('web')->get('/api/v1/admin/test/forget-timestamps', function (\Illuminate\Http\Request $request) {
            $request->session()->forget(['admin_authenticated_at', 'admin_expires_at']);

            return response()->noContent();
        });
        $this->adminRequest('GET', 'test/forget-timestamps', $session)->assertNoContent();
        $this->adminRequest('GET', 'auth/me', $session)->assertUnauthorized();
    }

    public function test_regular_user_cannot_access_admin_endpoint(): void
    {
        // Create a regular user (not admin)
        $user = User::factory()->create([
            'email' => 'user@example.test',
            'password' => Hash::make('password123'),
        ]);

        $this->actingAs($user, 'web');

        $response = $this->getJson('/api/v1/admin/auth/me');
        $response->assertUnauthorized()
            ->assertJson(['success' => false, 'code' => 'UNAUTHENTICATED']);
    }
}
