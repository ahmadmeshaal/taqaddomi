<?php

namespace Tests\Feature\Admin\Auth;

use App\Services\Admin\AdminAccountSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class AdminRecentReauthenticationTest extends AdminAuthTestCase
{
    public function test_window_is_bound_to_an_active_session_and_generation(): void
    {
        Route::middleware(['web', 'admin.auth', 'admin.reauth'])
            ->get('/api/v1/admin/test/fresh', fn () => response()->noContent());
        [$admin, , $codes] = $this->createAdminWithTotp();
        [$other, , $otherCodes] = $this->createAdminWithTotp();
        $first = $this->authenticate($admin, $codes[0]);
        $second = $this->authenticate($admin, $codes[1]);
        $unrelated = $this->authenticate($other, $otherCodes[0]);
        $this->adminRequest('GET', 'test/fresh', $first)->assertForbidden()->assertJsonPath('code', 'REAUTHENTICATION_REQUIRED');
        $this->reauth($first, $codes[2])->assertOk();
        $this->adminRequest('GET', 'test/fresh', $first)->assertNoContent();
        $this->adminRequest('GET', 'test/fresh', $first)->assertNoContent();
        $this->adminRequest('GET', 'test/fresh', $second)->assertForbidden();
        $this->adminRequest('GET', 'test/fresh', $unrelated)->assertForbidden();

        $this->travel(5)->minutes();
        $this->adminRequest('GET', 'test/fresh', $first)->assertForbidden();
        $this->reauth($first, $codes[3])->assertOk();
        $admin->increment('auth_version');
        $this->adminRequest('GET', 'test/fresh', $first)->assertUnauthorized();
    }

    public function test_authorized_security_invalidation_deactivates_only_the_target_and_revokes_its_sessions(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        [$super, , $superCodes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $target = $this->authenticate($admin, $codes[0]);
        $pending = $this->beginLogin($admin);
        $actor = $this->authenticate($super, $superCodes[0]);
        $version = $admin->refresh()->auth_version;

        Route::middleware(['web', 'admin.auth', 'admin.reauth'])->post('/api/v1/admin/test/deactivate',
            function (Request $request, AdminAccountSecurity $security) use ($admin) {
                $security->invalidate($request, $admin, deactivate: true);

                return response()->noContent();
            });
        $this->reauth($target, $codes[1])->assertOk();
        $this->adminRequest('POST', 'test/deactivate', $target)->assertForbidden();
        $this->reauth($actor, $superCodes[1])->assertOk();
        $this->adminRequest('POST', 'test/deactivate', $actor)->assertNoContent();
        $this->assertFalse($admin->refresh()->isActive());
        $this->assertSame($version + 1, $admin->auth_version);
        $this->adminRequest('GET', 'auth/me', $target)->assertUnauthorized();
        $this->verifyCode($pending, $codes[2])->assertUnauthorized();
        $this->adminRequest('GET', 'auth/me', $actor)->assertOk();
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $super->id, 'target_id' => $admin->id, 'action' => 'admin.security_invalidated']);
    }
}
