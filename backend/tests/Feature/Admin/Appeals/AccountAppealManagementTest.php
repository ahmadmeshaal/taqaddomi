<?php

namespace Tests\Feature\Admin\Appeals;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Admin\AuditLog;
use App\Models\Moderation\AccountAppeal;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Notifications\AppealWorkflowNotification;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class AccountAppealManagementTest extends AdminAuthTestCase
{
    private const RESOLUTION = 'Synthetic restriction reviewed against platform policy.';

    private function fixture(Admin $issuer, string $type = 'suspend_account', array $attributes = []): array
    {
        $user = User::factory()->create(['account_status' => $type === 'ban_account' ? 'banned' : 'suspended', 'auth_version' => 9]);
        $action = ModerationAction::forceCreate($attributes + ['admin_id' => $issuer->id, 'issuer_role' => $issuer->role,
            'target_type' => 'user', 'target_id' => $user->id, 'action_type' => $type, 'reason' => 'Internal restriction reason sentinel.',
            'starts_at' => now()->subDay(), 'ends_at' => $type === 'ban_account' ? null : now()->addDays(7), 'status' => 'active']);
        $appeal = AccountAppeal::factory()->create(['user_id' => $user->id, 'moderation_action_id' => $action->id, 'reason' => 'Private appeal statement sentinel.']);

        return [$appeal, $action, $user];
    }

    private function mutate($login, AccountAppeal $appeal, string $operation, array $input = [])
    {
        return $this->adminRequest('POST', 'appeals/'.$appeal->id.'/'.$operation, $login,
            $input + [in_array($operation, ['approve', 'reject'], true) ? 'resolution' : 'reason' => self::RESOLUTION]);
    }

    public function test_lists_queue_filters_statistics_and_details_do_not_leak_statements(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        $this->adminRequest('GET', 'appeals/statistics', $login)->assertOk()->assertJsonPath('data.total', 0)->assertJsonPath('data.average_recorded_decision_seconds', null);
        [$appeal] = $this->fixture($actor);
        foreach (['appeals', 'appeals/queue', 'appeals/statistics', 'appeals/'.$appeal->id, 'appeals/'.$appeal->id.'/history'] as $path) {
            $response = $this->adminRequest('GET', $path, $login)->assertOk();
            $this->assertStringNotContainsString('Private appeal statement sentinel.', $response->getContent());
            $this->assertStringNotContainsString('Internal restriction reason sentinel.', $response->getContent());
        }
        $this->adminRequest('GET', 'appeals?search='.$appeal->id.'&status=pending&action_type=suspend_account&scope=unassigned', $login)->assertOk()->assertJsonPath('data.pagination.total', 1);
        foreach (['search=private-text', 'per_page=101', 'sort_by=reason', 'user_id=1', 'created_from=2026-12-06&created_to=2026-12-05'] as $query) {
            $this->adminRequest('GET', 'appeals?'.$query, $login)->assertUnprocessable();
        }
        $this->adminRequest('GET', 'appeals?scope=escalated', $login)->assertForbidden();
        $this->adminRequest('GET', 'appeals/99999999', $login)->assertNotFound();
    }

    public function test_temporary_approval_is_atomic_idempotent_and_deduplicates_notices(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$appeal, $action, $user] = $this->fixture($actor);
        $this->mutate($login, $appeal, 'claim')->assertOk();
        $this->adminRequest('GET', 'appeals/'.$appeal->id, $login)->assertOk()->assertJsonPath('data.statement', $appeal->reason)->assertJsonPath('data.available_decisions.1', 'approve');
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'appeal-approval-001']);
        $this->mutate($login, $appeal, 'approve')->assertOk()->assertJsonPath('data.status', 'approved');
        $this->mutate($login, $appeal, 'approve')->assertOk();
        $this->mutate($login, $appeal, 'approve', ['resolution' => 'A distinct valid decision reason.'])->assertConflict();
        $this->assertSame('revoked', $action->fresh()->status);
        $this->assertSame('active', $user->fresh()->account_status);
        $this->assertSame(9, $user->fresh()->auth_version);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_type', 'user')->where('tokenable_id', $user->id)->count());
        $this->assertSame(2, $user->notifications()->count());
        $this->assertSame(1, $user->notifications()->where('type', 'user.suspension_restored')->count());
        $this->assertSame(1, AuditLog::where('action', 'appeal.approved')->count());
        $this->assertDatabaseHas('account_appeals', ['id' => $appeal->id, 'reviewed_by' => $actor->id]);
        $this->adminRequest('GET', 'appeals/'.$appeal->id, $login)->assertOk()->assertJsonPath('data.statement', null);
    }

    public function test_approval_preserves_other_effective_restrictions(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$appeal, $action, $user] = $this->fixture($actor);
        $other = ModerationAction::forceCreate(['admin_id' => $actor->id, 'issuer_role' => 'admin', 'target_type' => 'user', 'target_id' => $user->id,
            'action_type' => 'suspend_account', 'reason' => self::RESOLUTION, 'status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addDays(3)]);
        $this->mutate($login, $appeal, 'claim')->assertOk();
        $this->mutate($login, $appeal, 'approve')->assertOk();
        $this->assertSame('suspended', $user->fresh()->account_status);
        $this->assertSame('active', $other->fresh()->status);
        $this->assertSame('revoked', $action->fresh()->status);
    }

    public function test_permanent_approval_and_receipt_replay_require_fresh_single_use_proof(): void
    {
        [$ordinary, , $codes] = $this->createAdminWithTotp();
        [$super, , $superCodes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($ordinary, $codes[0]);
        $root = $this->authenticate($super, $superCodes[0]);
        [$appeal, $action, $user] = $this->fixture($super, 'ban_account');
        $this->mutate($login, $appeal, 'claim')->assertOk();
        $this->mutate($login, $appeal, 'approve')->assertForbidden();
        $this->mutate($login, $appeal, 'reject')->assertForbidden();
        $this->mutate($root, $appeal, 'assign', ['admin_id' => $super->id])->assertOk();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'permanent-appeal-001']);
        $this->mutate($root, $appeal, 'approve')->assertForbidden()->assertJsonPath('code', 'REAUTHENTICATION_REQUIRED');
        $this->reauth($root, $superCodes[1])->assertOk();
        $this->mutate($root, $appeal, 'approve')->assertOk();
        $this->mutate($root, $appeal, 'approve')->assertForbidden();
        $this->reauth($root, $superCodes[2])->assertOk();
        $this->mutate($root, $appeal, 'approve')->assertOk();
        $this->mutate($root, $appeal, 'approve')->assertForbidden();
        $this->assertSame('revoked', $action->fresh()->status);
        $this->assertSame('active', $user->fresh()->account_status);
        $this->assertSame(1, AuditLog::where('action', 'appeal.approved')->count());
    }

    public function test_rejection_requires_issuer_authority_and_preserves_action_and_user(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        [$super, , $superCodes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $root = $this->authenticate($super, $superCodes[0]);
        [$appeal, $action, $user] = $this->fixture($super);
        $this->mutate($login, $appeal, 'claim')->assertOk();
        $this->mutate($login, $appeal, 'approve')->assertForbidden();
        $this->mutate($login, $appeal, 'reject')->assertForbidden();
        $this->mutate($root, $appeal, 'assign', ['admin_id' => $super->id])->assertOk();
        $before = $action->fresh()->getRawOriginal();
        $this->mutate($root, $appeal, 'reject')->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame($before, $action->fresh()->getRawOriginal());
        $this->assertSame('suspended', $user->fresh()->account_status);
        $this->assertSame(9, $user->fresh()->auth_version);
        [$permanent, $ban, $bannedUser] = $this->fixture($super, 'ban_account');
        $this->mutate($root, $permanent, 'claim')->assertOk();
        $this->mutate($root, $permanent, 'reject')->assertOk();
        $this->assertSame('active', $ban->fresh()->status);
        $this->assertSame('banned', $bannedUser->fresh()->account_status);
    }

    public function test_assignment_and_release_revoke_exclusive_inspection_immediately(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        [$other, , $otherCodes] = $this->createAdminWithTotp();
        [$super, , $superCodes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $second = $this->authenticate($other, $otherCodes[0]);
        $root = $this->authenticate($super, $superCodes[0]);
        [$appeal] = $this->fixture($actor);
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'appeal-claim-001']);
        $this->mutate($login, $appeal, 'claim')->assertOk();
        $this->mutate($login, $appeal, 'claim')->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'appeal.claimed')->count());
        $this->mutate($second, $appeal, 'claim')->assertConflict();
        $this->adminRequest('GET', 'appeals/'.$appeal->id, $root)->assertOk()->assertJsonPath('data.statement', null);
        $this->mutate($login, $appeal, 'assign', ['admin_id' => $other->id])->assertForbidden();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'appeal-reassign-001']);
        $this->mutate($root, $appeal, 'assign', ['admin_id' => $other->id])->assertOk();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'appeal-claim-001']);
        $this->mutate($login, $appeal, 'claim')->assertConflict();
        $this->adminRequest('GET', 'appeals/'.$appeal->id, $login)->assertNotFound();
        $this->adminRequest('GET', 'appeals', $login)->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->adminRequest('GET', 'appeals/'.$appeal->id, $second)->assertOk()->assertJsonPath('data.statement', $appeal->reason);
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'appeal-release-001']);
        $this->mutate($second, $appeal, 'release')->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertNull($appeal->fresh()->reviewed_by);
        $this->adminRequest('GET', 'appeals/'.$appeal->id, $second)->assertOk()->assertJsonPath('data.statement', null);
    }

    public function test_escalation_stays_protected_after_release_and_notifies_only_admins(): void
    {
        Notification::fake();
        [$actor, , $codes] = $this->createAdminWithTotp();
        [$super, , $superCodes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $root = $this->authenticate($super, $superCodes[0]);
        [$appeal, $action, $user] = $this->fixture($actor);
        $this->mutate($login, $appeal, 'claim')->assertOk();
        $this->mutate($login, $appeal, 'escalate')->assertOk()->assertJsonPath('data.assignment_state', 'unassigned');
        $this->mutate($login, $appeal, 'claim')->assertForbidden();
        $this->adminRequest('GET', 'appeals/queue', $login)->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->adminRequest('GET', 'appeals/queue?scope=escalated', $root)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->mutate($root, $appeal, 'claim')->assertOk();
        $this->mutate($root, $appeal, 'release')->assertOk();
        $this->mutate($login, $appeal, 'claim')->assertForbidden();
        $this->assertSame('active', $action->fresh()->status);
        Notification::assertSentTo($super, AppealWorkflowNotification::class);
        Notification::assertNotSentTo($user, AppealWorkflowNotification::class);
    }

    public function test_inactive_unenrolled_and_unqualified_assignments_fail_and_deactivation_revokes_access(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        [$super, , $superCodes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $root = $this->authenticate($super, $superCodes[0]);
        [$appeal] = $this->fixture($actor);
        [$inactive] = $this->createAdminWithTotp(['is_active' => false]);
        $unenrolled = Admin::factory()->create();
        foreach ([$inactive, $unenrolled] as $reviewer) {
            $this->mutate($root, $appeal, 'assign', ['admin_id' => $reviewer->id])->assertUnprocessable();
        }
        config(['admin_permissions' => array_replace(config('admin_permissions'), ['appeals.review' => false])]);
        $this->mutate($root, $appeal, 'assign', ['admin_id' => $actor->id])->assertUnprocessable();
        config(['admin_permissions' => array_replace(config('admin_permissions'), ['appeals.review' => true])]);
        $this->mutate($login, $appeal, 'claim')->assertOk();
        $actor->forceFill(['is_active' => false])->save();
        $this->adminRequest('GET', 'appeals/'.$appeal->id, $login)->assertUnauthorized();
        $this->adminRequest('GET', 'appeals?inactive_reviewer=1', $root)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->mutate($root, $appeal, 'assign', ['admin_id' => $super->id])->assertOk();
    }

    public function test_inactive_actions_and_voluntary_account_states_cannot_be_approved(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        foreach (['expired', 'revoked', 'deactivated', 'pending_deletion'] as $state) {
            [$appeal, $action, $user] = $this->fixture($actor);
            if ($state === 'expired') {
                $action->forceFill(['ends_at' => now()])->save();
            } elseif ($state === 'revoked') {
                $action->forceFill(['status' => 'revoked', 'revoked_at' => now()])->save();
            } else {
                $user->forceFill(['account_status' => $state])->save();
            }
            $this->mutate($login, $appeal, 'claim')->assertOk();
            $this->mutate($login, $appeal, 'approve')->assertConflict();
            $this->assertSame('under_review', $appeal->fresh()->status);
        }
    }

    public function test_mismatched_owner_unsupported_actions_and_terminal_appeals_fail_closed(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$appeal, $action] = $this->fixture($actor);
        $appeal->forceFill(['user_id' => User::factory()->create()->id])->save();
        $this->adminRequest('GET', 'appeals/'.$appeal->id, $login)->assertNotFound();
        $this->mutate($login, $appeal, 'claim')->assertConflict();
        $this->assertSame('active', $action->fresh()->status);
        [$unsupported] = $this->fixture($actor, 'warning');
        $this->mutate($login, $unsupported, 'claim')->assertConflict();
        [$withdrawn] = $this->fixture($actor);
        $withdrawn->forceFill(['status' => 'withdrawn'])->save();
        $this->mutate($login, $withdrawn, 'claim')->assertConflict();
        $this->mutate($login, $withdrawn, 'approve')->assertNotFound();
    }

    public function test_sensitive_inspection_and_decision_audit_failures_disclose_nothing_and_roll_back(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$appeal, $action, $user] = $this->fixture($actor);
        $report = Report::factory()->create(['reportable_type' => 'user', 'reportable_id' => $user->id, 'status' => 'resolved', 'evidence' => ['private' => 'Closed report evidence sentinel.']]);
        $action->forceFill(['report_id' => $report->id])->save();
        $this->mutate($login, $appeal, 'claim')->assertOk();
        $response = $this->adminRequest('GET', 'appeals/'.$appeal->id, $login)->assertOk();
        $this->assertStringNotContainsString('Closed report evidence sentinel.', $response->getContent());
        AuditLog::creating(fn ($audit) => str_starts_with($audit->action, 'appeal.') ? throw new \RuntimeException('Synthetic appeal audit failure') : null);
        try {
            $response = $this->adminRequest('GET', 'appeals/'.$appeal->id, $login)->assertStatus(500);
            $this->assertStringNotContainsString($appeal->reason, $response->getContent());
            $this->mutate($login, $appeal, 'approve')->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertSame('active', $action->fresh()->status);
        $this->assertSame('suspended', $user->fresh()->account_status);
        $this->assertSame('under_review', $appeal->fresh()->status);
        $this->assertSame('resolved', $report->fresh()->status);
        $this->assertSame(0, AuditLog::where('action', 'user.suspension_restored')->count());
        $this->assertSame(0, $user->notifications()->count());
    }

    public function test_authorization_csrf_and_validation_are_preserved(): void
    {
        $this->adminRequest('GET', 'appeals')->assertUnauthorized();
        [$actor, , $codes] = $this->createAdminWithTotp();
        $pending = $this->beginLogin($actor);
        $this->adminRequest('GET', 'appeals', $pending)->assertUnauthorized();
        $login = $this->verifyCode($pending, $codes[0])->assertOk();
        [$appeal] = $this->fixture($actor);
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->adminRequest('POST', 'appeals/'.$appeal->id.'/claim')->assertStatus(419);
        $this->mutate($login, $appeal, 'claim')->assertOk();
        $this->mutate($login, $appeal, 'approve', ['resolution' => ' ', 'status' => 'approved'])->assertUnprocessable();
        config(['admin_permissions' => array_replace(config('admin_permissions'), ['appeals.resolve_temporary' => false])]);
        $this->mutate($login, $appeal, 'reject')->assertForbidden();
        config(['admin_permissions' => array_replace(config('admin_permissions'), ['appeals.view' => false])]);
        $this->adminRequest('GET', 'appeals', $login)->assertForbidden();
        $this->assertSame('under_review', $appeal->fresh()->status);
    }

    public function test_recorded_decisions_use_decision_period_instead_of_creation_period(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$appeal, $action] = $this->fixture($actor);
        $appeal->forceFill(['created_at' => now()->subDays(3)])->save();
        $this->mutate($login, $appeal, 'claim')->assertOk();
        $this->mutate($login, $appeal, 'reject')->assertOk();
        $this->adminRequest('GET', 'appeals/statistics?created_from='.today()->toDateString().'&created_to='.today()->toDateString(), $login)
            ->assertOk()->assertJsonPath('data.total', 0)->assertJsonPath('data.decisions_during_period', 1);
        $this->adminRequest('GET', 'appeals/'.$appeal->id.'/history', $login)->assertOk()->assertJsonPath('data.pagination.total', 2);
        $this->assertSame('active', $action->fresh()->status);
    }

    public function test_failed_permanent_decision_rolls_back_the_reversal_and_proof_consumption(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        [$appeal, $action, $user] = $this->fixture($actor, 'ban_account');
        $this->mutate($login, $appeal, 'claim')->assertOk();
        $this->reauth($login, $codes[1])->assertOk();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'permanent-audit-001']);
        AuditLog::creating(fn ($audit) => $audit->action === 'appeal.approved' ? throw new \RuntimeException('Synthetic decision audit failure') : null);
        try {
            $this->mutate($login, $appeal, 'approve')->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertSame('active', $action->fresh()->status);
        $this->assertSame('banned', $user->fresh()->account_status);
        $this->assertSame('under_review', $appeal->fresh()->status);
        $this->assertSame(0, $user->notifications()->count());
        $this->mutate($login, $appeal, 'approve')->assertOk();
        $this->mutate($login, $appeal, 'approve')->assertForbidden()->assertJsonPath('code', 'REAUTHENTICATION_REQUIRED');
    }
}
