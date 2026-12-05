<?php

namespace Tests\Feature\Admin\Administrators;

use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class AdministratorSessionsTest extends AdminAuthTestCase
{
    public function test_cross_account_listing_and_revocation_are_scoped_and_proof_is_single_use(): void
    {
        [$owner, $ownerSecret] = $this->createAdminWithTotp(['role' => 'super_admin']);
        [$target, $targetSecret] = $this->createAdminWithTotp();
        $ownerLogin = $this->authenticate($owner, $this->otp($ownerSecret));
        $targetLogin = $this->authenticate($target, $this->otp($targetSecret));
        $list = $this->adminRequest('GET', 'admins/'.$target->id.'/sessions', $ownerLogin)->assertOk();
        $this->assertSame(1, $list->json('data.pagination.total'));
        $ref = $list->json('data.items.0.session_ref');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $ref);
        $this->assertStringNotContainsString($this->sessionId($targetLogin), $list->getContent());
        $this->adminRequest('DELETE', 'admins/'.$target->id.'/sessions/'.$ref, $ownerLogin)->assertForbidden();
        $this->reauth($ownerLogin, $this->otp($ownerSecret, 1))->assertOk();
        $this->adminRequest('DELETE', 'admins/'.$target->id.'/sessions/'.$ref, $ownerLogin)->assertOk();
        $this->adminRequest('GET', 'auth/me', $targetLogin)->assertUnauthorized();
        $this->adminRequest('GET', 'auth/me', $ownerLogin)->assertOk();
        $this->adminRequest('DELETE', 'admins/'.$target->id.'/sessions/'.$ref, $ownerLogin)->assertForbidden();
    }

    public function test_bulk_revocation_invalidates_target_generation_but_preserves_controller(): void
    {
        [$owner, $ownerSecret] = $this->createAdminWithTotp(['role' => 'super_admin']);
        [$target, $targetSecret] = $this->createAdminWithTotp();
        $targetLogin = $this->authenticate($target, $this->otp($targetSecret));
        $ownerLogin = $this->authenticate($owner, $this->otp($ownerSecret));
        $oldVersion = $target->fresh()->auth_version;
        $this->reauth($ownerLogin, $this->otp($ownerSecret, 1))->assertOk();
        $this->adminRequest('POST', 'admins/'.$target->id.'/sessions/revoke-all', $ownerLogin,
            ['reason' => 'Administrative security review'])->assertOk()
            ->assertJsonPath('data.revoked_sessions_count', 1);
        $this->assertGreaterThan($oldVersion, $target->fresh()->auth_version);
        $this->adminRequest('GET', 'auth/me', $ownerLogin)->assertOk();
        $this->adminRequest('GET', 'auth/me', $targetLogin)->assertUnauthorized();
    }
}
