<?php

namespace Tests\Feature\Admin\Auth;

use App\Models\Account\User;
use App\Services\Admin\AdminAuthorizationService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

class AdminAuthorizationTest extends AdminAuthTestCase
{
    public function test_role_catalog_and_gates_deny_unknown_abilities_and_unsupported_actors(): void
    {
        [$admin] = $this->createAdminWithTotp();
        [$super] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $service = app(AdminAuthorizationService::class);
        $catalog = config('admin_permissions');

        $ordinary = $service->permissionsFor($admin);
        $this->assertSame(array_keys(array_filter($catalog)), $ordinary);
        $this->assertContains('reports.review', $ordinary);
        $this->assertNotContains('users.ban', $ordinary);
        $this->assertNotContains('admins.sessions.revoke', $ordinary);
        $this->assertNotContains('security.settings.manage', $ordinary);
        $this->assertSame(array_keys($catalog), $service->permissionsFor($super));
        $this->assertTrue(Gate::forUser($admin)->allows('reports.review'));
        $this->assertFalse(Gate::forUser($admin)->allows('users.ban'));
        $this->assertTrue(Gate::forUser($super)->allows('users.ban'));
        $this->assertFalse(Gate::forUser($super)->allows('typo.ban'));
        $this->assertFalse(Gate::forUser(User::factory()->make())->allows('reports.review'));
        $admin->forceFill(['role' => 'unexpected']);
        $this->assertSame([], $service->permissionsFor($admin));
        $super->forceFill(['is_active' => false]);
        $this->assertFalse(Gate::forUser($super)->allows('reports.review'));
    }

    public function test_permission_endpoint_uses_current_identity_and_returns_no_store(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        [$super, $superSecret] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $this->adminRequest('GET', 'auth/permissions')->assertUnauthorized();
        $pending = $this->beginLogin($admin);
        $this->adminRequest('GET', 'auth/permissions', $pending)->assertUnauthorized();
        $ordinary = $this->verifyCode($pending, $this->otp($secret))->assertOk();
        $this->adminRequest('GET', 'auth/permissions?role=super_admin', $ordinary)->assertUnprocessable();
        $response = $this->adminRequest('GET', 'auth/permissions', $ordinary)->assertOk()
            ->assertJsonPath('data.role', 'admin')->assertJsonPath('data.permissions', array_keys(array_filter(config('admin_permissions'))));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->adminRequest('GET', 'auth/permissions', $this->authenticate($super, $this->otp($superSecret)))
            ->assertOk()->assertJsonPath('data.role', 'super_admin')
            ->assertJsonPath('data.permissions', array_keys(config('admin_permissions')));
    }

    public function test_middleware_requires_completed_authentication_and_every_listed_permission(): void
    {
        Route::middleware(['web', 'admin.auth', 'admin.super', 'admin.permission:users.ban'])
            ->get('/api/v1/admin/test/permanent', fn () => response()->noContent())->name('test.permanent');
        Route::middleware(['web', 'admin.auth', 'admin.permission:reports.view,reports.review'])
            ->get('/api/v1/admin/test/reports', fn () => response()->noContent());
        Route::middleware(['web', 'admin.auth', 'admin.permission:reports.view,typo.ban'])
            ->get('/api/v1/admin/test/unknown', fn () => response()->noContent())->name('test.unknown');

        [$admin, $secret] = $this->createAdminWithTotp();
        [$super, $superSecret] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $this->adminRequest('GET', 'test/permanent')->assertUnauthorized();
        $pending = $this->beginLogin($admin);
        $this->adminRequest('GET', 'test/permanent', $pending)->assertUnauthorized();

        $ordinary = $this->verifyCode($pending, $this->otp($secret))->assertOk();
        $this->adminRequest('GET', 'test/permanent', $ordinary)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->adminRequest('GET', 'test/permanent', $ordinary)->assertForbidden();
        $this->assertSame(1, $admin->securityEvents()->where('event_type', 'admin_super_access_denied')->count());
        $this->adminRequest('GET', 'test/reports', $ordinary)->assertNoContent();

        $session = $this->authenticate($super, $this->otp($superSecret));
        $this->adminRequest('GET', 'test/permanent', $session)->assertNoContent();
        $this->adminRequest('GET', 'test/unknown', $session)->assertForbidden();
        $this->assertDatabaseHas('security_events', ['admin_id' => $super->id, 'event_type' => 'admin_permission_denied']);
        $super->forceFill(['is_active' => false])->save();
        $this->adminRequest('GET', 'test/permanent', $session)->assertUnauthorized();
    }

    public function test_credentialed_cors_uses_only_the_approved_origin(): void
    {
        config(['cors.allowed_origins' => ['https://dashboard.example.test', 'https://staff.example.test']]);
        $headers = [
            'HTTP_ORIGIN' => 'https://dashboard.example.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'DELETE',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'x-csrf-token',
        ];
        $path = '/api/v1/admin/auth/sessions/'.str_repeat('a', 64);
        $this->call('OPTIONS', $path, server: $headers)->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://dashboard.example.test')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
        $headers['HTTP_ORIGIN'] = 'https://unapproved.example.test';
        $this->call('OPTIONS', $path, server: $headers)->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_administrative_cookie_has_production_security_attributes(): void
    {
        $this->app->instance('env', 'production');
        $response = $this->adminRequest('GET', 'csrf-token')->assertOk()->assertCookie(self::ADMIN_COOKIE);
        $cookie = $response->getCookie(self::ADMIN_COOKIE, false);
        $this->assertSame('/api/v1/admin', $cookie->getPath());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertNotSame($response->getCookie(self::ADMIN_COOKIE)->getValue(), $cookie->getValue());
    }
}
