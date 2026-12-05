<?php

namespace Tests\Feature\Admin\Administrators;

use App\Mail\AdminInvitationMail;
use App\Models\Admin\Admin;
use App\Models\Admin\AdminInvitation;
use App\Models\Admin\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class AdministratorManagementTest extends AdminAuthTestCase
{
    public function test_management_requires_super_admin_and_protects_the_owner(): void
    {
        $this->adminRequest('GET', 'admins')->assertUnauthorized();
        [$ordinary, $ordinarySecret] = $this->createAdminWithTotp();
        $ordinaryLogin = $this->authenticate($ordinary, $this->otp($ordinarySecret));
        $this->adminRequest('GET', 'admins', $ordinaryLogin)->assertForbidden();

        [$owner, $secret] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($owner, $this->otp($secret));
        $this->adminRequest('GET', 'admins', $login)->assertOk()->assertJsonPath('data.pagination.total', 2);
        $this->adminRequest('POST', 'admins/'.$owner->id.'/deactivate', $login, ['reason' => 'Administrative duties ended'])->assertForbidden();
        $this->assertTrue($owner->fresh()->isActive());
    }

    public function test_creation_delivers_one_time_invitation_without_exposing_its_token(): void
    {
        Mail::fake();
        [$owner, $secret] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($owner, $this->otp($secret));
        $this->adminRequest('POST', 'admins', $login, ['full_name' => 'New Admin', 'username' => 'new_admin',
            'email' => 'new.admin@example.test'])->assertForbidden();
        $this->reauth($login, $this->otp($secret, 1))->assertOk();
        $created = $this->adminRequest('POST', 'admins', $login, ['full_name' => 'New Admin', 'username' => 'new_admin',
            'email' => 'new.admin@example.test'])->assertCreated()->assertJsonPath('data.role', 'admin');
        $target = Admin::findOrFail($created->json('data.id'));
        $this->assertFalse($target->hasTwoFactorEnabled());
        $this->assertNotEquals(self::PASSWORD, $target->password);
        $invite = AdminInvitation::query()->sole();
        $this->assertSame(64, strlen($invite->token_hash));
        $this->assertStringNotContainsString($invite->token_hash, $created->getContent());
        Mail::assertSent(AdminInvitationMail::class, 1);
        Mail::assertSent(AdminInvitationMail::class, fn ($mail) => $mail->hasTo('new.admin@example.test'));
        $this->adminRequest('POST', 'admins', $login, ['full_name' => 'Other Admin', 'username' => 'other_admin',
            'email' => 'other@example.test'])->assertForbidden();
    }

    public function test_invitation_enrollment_is_restricted_single_use_and_requires_fresh_login(): void
    {
        Mail::fake();
        [$owner, $secret] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($owner, $this->otp($secret));
        $this->reauth($login, $this->otp($secret, 1))->assertOk();
        $this->adminRequest('POST', 'admins', $login, ['full_name' => 'Invited Admin', 'username' => 'invited_admin',
            'email' => 'invited@example.test'])->assertCreated();
        $mail = null;
        Mail::assertSent(AdminInvitationMail::class, function ($sent) use (&$mail) {
            $mail = $sent;

            return true;
        });
        preg_match('/#token=([a-f0-9]{64})/', $mail->enrollmentUrl, $matches);
        $token = $matches[1];
        $invite = AdminInvitation::query()->sole();
        $this->assertSame(hash('sha256', $token), $invite->token_hash);
        $validated = $this->adminRequest('POST', 'auth/enrollment/validate', data: ['token' => $token])->assertOk();
        $this->adminRequest('GET', 'dashboard/overview', $validated)->assertUnauthorized();
        $setup = $this->adminRequest('POST', 'auth/enrollment/setup', $validated, [
            'password' => 'NewAdmin!Password123', 'password_confirmation' => 'NewAdmin!Password123',
        ])->assertOk();
        $setupKey = $setup->json('data.setup_key');
        $this->assertStringNotContainsString($setupKey, DB::table('admin_sessions')->whereNotNull('payload')->pluck('payload')->implode(' '));
        $confirmed = $this->adminRequest('POST', 'auth/enrollment/confirm', $validated, ['code' => $this->otp($setupKey)])
            ->assertOk()->assertJsonPath('data.authenticated', false);
        $this->assertCount(10, $confirmed->json('data.recovery_codes'));
        $this->assertNotSame($token, $invite->fresh()->token_hash);
        $this->assertNotNull($invite->fresh()->consumed_at);
        $this->adminRequest('POST', 'auth/enrollment/validate', data: ['token' => $token])->assertUnauthorized();
        $this->adminRequest('POST', 'auth/enrollment/confirm', $validated, ['code' => $this->otp($setupKey)])->assertUnauthorized();
        $target = Admin::query()->where('email', 'invited@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('NewAdmin!Password123', $target->password));
        $this->assertTrue($target->hasTwoFactorEnabled());
        $this->assertNotSame($setupKey, $target->twoFactor->getRawOriginal('encrypted_secret'));
        $this->assertFalse(Hash::check($confirmed->json('data.recovery_codes.0'), $target->twoFactor->recovery_code_hashes[1]));
    }

    public function test_creation_rejects_role_duplicate_identity_and_rolls_back_when_audit_fails(): void
    {
        Mail::fake();
        [$owner, $secret, $recovery] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($owner, $this->otp($secret));
        $this->reauth($login, $this->otp($secret, 1))->assertOk();
        $payload = ['full_name' => 'First Admin', 'username' => 'first_admin', 'email' => 'first@example.test'];
        $this->adminRequest('POST', 'admins', $login, $payload + ['role' => 'super_admin'])->assertUnprocessable();
        AuditLog::creating(fn () => throw new \RuntimeException('Forced audit failure'));
        try {
            $this->adminRequest('POST', 'admins', $login, $payload)->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertDatabaseMissing('admins', ['email' => 'first@example.test']);
        $this->assertDatabaseCount('admin_invitations', 0);
        $this->reauth($login, $recovery[0])->assertOk();
        $this->adminRequest('POST', 'admins', $login, $payload)->assertCreated();
        $this->reauth($login, $recovery[1])->assertOk();
        $this->adminRequest('POST', 'admins', $login, $payload)->assertUnprocessable();
    }

    public function test_profile_update_allows_only_identity_display_fields_and_protects_super_admin(): void
    {
        [$owner, $secret] = $this->createAdminWithTotp(['role' => 'super_admin']);
        [$target] = $this->createAdminWithTotp();
        $login = $this->authenticate($owner, $this->otp($secret));
        $this->reauth($login, $this->otp($secret, 1))->assertOk();
        $this->adminRequest('PATCH', 'admins/'.$target->id, $login, ['email' => 'takeover@example.test'])->assertUnprocessable();
        $this->adminRequest('PATCH', 'admins/'.$owner->id, $login, ['full_name' => 'Changed'])->assertForbidden();
        $this->adminRequest('PATCH', 'admins/'.$target->id, $login, ['full_name' => 'Updated Name'])->assertOk()
            ->assertJsonPath('data.full_name', 'Updated Name');
        $this->assertDatabaseHas('audit_logs', ['target_type' => 'admin', 'target_id' => $target->id, 'action' => 'admin.updated']);
    }

    public function test_statistics_details_activity_and_reissue_show_only_safe_state(): void
    {
        Mail::fake();
        [$owner, $secret, $recovery] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($owner, $this->otp($secret));
        $this->reauth($login, $this->otp($secret, 1))->assertOk();
        $created = $this->adminRequest('POST', 'admins', $login, [
            'full_name' => 'Pending Admin', 'username' => 'pending_admin', 'email' => 'pending@example.test',
        ])->assertCreated();
        $targetId = $created->json('data.id');
        $this->adminRequest('GET', 'admins/statistics', $login)->assertOk()
            ->assertJsonPath('data.pending_enrollment', 1)->assertJsonPath('data.super_admins', 1);
        $detail = $this->adminRequest('GET', 'admins/'.$targetId, $login)->assertOk()
            ->assertJsonPath('data.account.enrollment_status', 'pending_enrollment');
        $this->assertStringNotContainsString('token_hash', $detail->getContent());
        $this->assertStringNotContainsString('password', $detail->getContent());
        $activity = $this->adminRequest('GET', 'admins/'.$targetId.'/activity-history', $login)->assertOk();
        $this->assertSame('admin.created', $activity->json('data.audit.items.0.action'));
        $this->assertStringNotContainsString('token_hash', $activity->getContent());

        $this->reauth($login, $recovery[0])->assertOk();
        $this->adminRequest('POST', 'admins/'.$targetId.'/invitation/resend', $login,
            ['reason' => 'Previous invitation expired before use'])->assertOk();
        $this->assertSame(2, AdminInvitation::query()->where('admin_id', $targetId)->count());
        $this->assertSame(1, AdminInvitation::query()->where('admin_id', $targetId)->whereNull('revoked_at')->count());
        Mail::assertSent(AdminInvitationMail::class, 2);
    }
}
