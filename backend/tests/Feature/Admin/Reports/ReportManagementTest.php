<?php

namespace Tests\Feature\Admin\Reports;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Admin\AuditLog;
use App\Models\Commerce\Product;
use App\Models\Messaging\Message;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Notifications\ReportWorkflowNotification;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class ReportManagementTest extends AdminAuthTestCase
{
    private const REASON = 'Verified report review and documented decision.';

    private function fixture(string $type = 'post'): array
    {
        $owner = User::factory()->create(['date_of_birth' => '1990-01-01', 'account_visibility' => 'private', 'account_status' => 'active']);
        $target = match ($type) {
            'user' => $owner,
            'entry' => Entry::factory()->create(['tracker_id' => Tracker::factory()->create(['user_id' => $owner->id, 'visibility' => 'private'])->id]),
            default => Post::factory()->published()->create(['user_id' => $owner->id, 'content' => 'Exact protected evidence.']),
        };
        $report = Report::factory()->create(['reportable_type' => $type, 'reportable_id' => $target->id,
            'description' => 'Private description sentinel.', 'evidence' => ['url' => 'http://internal/secret', 'path' => 'private/storage/sentinel']]);

        return [$report, $target, $owner];
    }

    private function workflow($login, Report $report, string $operation, array $extra = [])
    {
        return $this->adminRequest('POST', 'reports/'.$report->id.'/'.$operation, $login, $extra + [$operation === 'resolve' ? 'resolution_notes' : 'reason' => self::REASON]);
    }

    public function test_all_report_read_routes_return_safe_metadata_and_stable_queue_order(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$normal] = $this->fixture();
        [$urgent] = $this->fixture();
        $urgent->forceFill(['priority' => 'urgent'])->save();
        $queue = $this->adminRequest('GET', 'reports/queue?per_page=1', $login)->assertOk()
            ->assertJsonPath('data.items.0.id', $urgent->id)->assertJsonPath('data.pagination.total', 2);
        foreach (['reports', 'reports/statistics', 'reports/'.$normal->id, 'reports/'.$normal->id.'/history', 'reports/'.$normal->id.'/actions'] as $path) {
            $response = $this->adminRequest('GET', $path, $login)->assertOk();
            foreach (['Private description sentinel.', 'private/storage/sentinel', 'Exact protected evidence.'] as $secret) {
                $this->assertStringNotContainsString($secret, $response->getContent());
            }
        }
        $this->assertStringNotContainsString('Exact protected evidence.', $queue->getContent());
        $this->adminRequest('GET', 'reports?search=private-text', $login)->assertUnprocessable();
        $this->adminRequest('GET', 'reports?sort_by=evidence', $login)->assertUnprocessable();
        $this->adminRequest('GET', 'reports?per_page=101', $login)->assertUnprocessable();
        $this->adminRequest('GET', 'reports?scope=escalated', $login)->assertForbidden();
        $this->adminRequest('GET', 'reports?search='.$normal->id, $login)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->adminRequest('GET', 'reports?status=pending&priority=urgent&target_type=post&scope=unassigned', $login)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->adminRequest('GET', 'reports/statistics', $login)->assertOk()->assertJsonPath('data.by_status.pending', 2)->assertJsonPath('data.by_priority.urgent', 1);
    }

    public function test_claim_reassignment_revokes_both_new_and_legacy_evidence_paths(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        [$other, , $otherCodes] = $this->createAdminWithTotp();
        [$super, , $superCodes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $second = $this->authenticate($other, $otherCodes[0]);
        $root = $this->authenticate($super, $superCodes[0]);
        [$case, $post] = $this->fixture();
        $this->adminRequest('GET', 'reports/'.$case->id.'/evidence', $login)->assertConflict();
        $this->workflow($login, $case, 'claim')->assertOk()->assertJsonPath('data.assigned_to_admin_id', $actor->id);
        $this->workflow($login, $case, 'claim')->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'report.claim')->count());
        $this->workflow($second, $case, 'claim')->assertConflict();
        $this->adminRequest('GET', 'reports/'.$case->id.'/evidence', $root)->assertConflict();
        $this->adminRequest('GET', 'reports/'.$case->id.'/evidence', $login)->assertOk()->assertJsonPath('data.content.content', $post->content);
        $this->workflow($login, $case, 'assign', ['admin_id' => $other->id])->assertForbidden();
        $this->workflow($root, $case, 'assign', ['admin_id' => $other->id])->assertOk();
        $this->adminRequest('GET', 'reports/'.$case->id.'/evidence', $login)->assertNotFound();
        $this->adminRequest('GET', 'posts/'.$post->id.'?report_id='.$case->id, $login)->assertNotFound();
        $this->adminRequest('GET', 'reports/'.$case->id.'/evidence', $second)->assertOk();
        $this->assertNull($case->refresh()->reviewed_by);
        $this->adminRequest('GET', 'reports?per_page=1', $login)->assertOk()->assertJsonPath('data.pagination.total', 0);
    }

    public function test_assignment_rejects_inactive_unenrolled_and_unqualified_reviewers(): void
    {
        [$super, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($super, $codes[0]);
        [$case] = $this->fixture();
        [$inactive] = $this->createAdminWithTotp(['is_active' => false]);
        $pending = Admin::factory()->create();
        foreach ([$inactive, $pending] as $reviewer) {
            $this->workflow($login, $case, 'assign', ['admin_id' => $reviewer->id])->assertUnprocessable();
        }
        [$other] = $this->createAdminWithTotp();
        config(['admin_permissions' => array_replace(config('admin_permissions'), ['posts.moderate' => false])]);
        $this->workflow($login, $case, 'assign', ['admin_id' => $other->id])->assertUnprocessable();
        $this->assertNull($case->refresh()->assigned_to_admin_id);
    }

    public function test_resolution_dismissal_reopen_priority_release_and_durable_history(): void
    {
        Notification::fake();
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        [$case] = $this->fixture();
        $this->workflow($login, $case, 'resolve')->assertConflict();
        $case->forceFill(['created_at' => now()->subDays(5)])->save();
        $this->workflow($login, $case, 'claim')->assertOk();
        $this->workflow($login, $case, 'priority', ['priority' => 'urgent'])->assertOk();
        $this->workflow($login, $case, 'priority', ['priority' => 'urgent'])->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'report.priority')->count());
        $this->workflow($login, $case, 'release')->assertOk()->assertJsonPath('data.status', 'pending');
        $this->workflow($login, $case, 'claim')->assertOk();
        $this->workflow($login, $case, 'resolve')->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->adminRequest('GET', 'reports/'.$case->id.'/evidence', $login)->assertConflict();
        $this->workflow($login, $case, 'reopen')->assertForbidden();
        $this->reauth($login, $codes[1])->assertOk();
        $this->workflow($login, $case, 'reopen')->assertOk()->assertJsonPath('data.status', 'pending');
        $this->workflow($login, $case, 'reopen')->assertForbidden();
        $this->assertSame($actor->id, $case->refresh()->reviewed_by);
        $this->workflow($login, $case, 'claim')->assertOk();
        $this->workflow($login, $case, 'dismiss')->assertOk()->assertJsonPath('data.status', 'dismissed');
        $this->adminRequest('GET', 'reports/statistics', $login)->assertOk()->assertJsonPath('data.recorded_closures', 2);
        $this->adminRequest('GET', 'reports/statistics?created_from='.today()->toDateString().'&created_to='.today()->toDateString(), $login)
            ->assertOk()->assertJsonPath('data.received_during_period', 0)->assertJsonPath('data.closed_during_period', 2);
        $this->adminRequest('GET', 'reports/'.$case->id.'/history', $login)->assertOk()->assertJsonPath('data.pagination.total', 8);
        Notification::assertSentTo($case->reporter, ReportWorkflowNotification::class);
    }

    public function test_escalation_enters_protected_queue_without_punishment(): void
    {
        Notification::fake();
        [$actor, , $codes] = $this->createAdminWithTotp();
        [$super, , $rootCodes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $root = $this->authenticate($super, $rootCodes[0]);
        [$case] = $this->fixture();
        $this->workflow($login, $case, 'claim')->assertOk();
        $this->workflow($login, $case, 'escalate')->assertOk()->assertJsonPath('data.assignment_state', 'unassigned');
        $this->workflow($login, $case, 'claim')->assertForbidden();
        $this->adminRequest('GET', 'reports/queue', $login)->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->adminRequest('GET', 'reports/queue?scope=escalated', $root)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->workflow($root, $case, 'claim')->assertOk();
        $this->workflow($root, $case, 'escalate')->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'report.escalate')->count());
        $this->workflow($root, $case, 'release')->assertOk();
        $this->workflow($login, $case, 'claim')->assertForbidden();
        $this->assertDatabaseCount('moderation_actions', 0);
        Notification::assertSentTo($super, ReportWorkflowNotification::class);
    }

    public function test_report_content_actions_reuse_services_receipts_and_global_reversal(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$case, $target] = $this->fixture();
        $this->workflow($login, $case, 'claim')->assertOk();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'report-restrict-001']);
        $input = ['action_type' => 'restrict_content', 'reason' => self::REASON];
        $action = $this->adminRequest('POST', 'reports/'.$case->id.'/actions', $login, $input)->assertCreated()->json('data.moderation_action_id');
        $this->adminRequest('POST', 'reports/'.$case->id.'/actions', $login, $input)->assertOk()->assertJsonPath('data.moderation_action_id', $action);
        $this->adminRequest('POST', 'reports/'.$case->id.'/actions', $login, $input + ['target_id' => 999])->assertUnprocessable();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'report-restrict-002']);
        foreach (['moderation/actions', 'moderation/actions/statistics', 'moderation/actions/'.$action, 'reports/'.$case->id.'/actions'] as $path) {
            $this->adminRequest('GET', $path, $login)->assertOk();
        }
        $this->workflow($login, $case, 'dismiss')->assertConflict();
        $this->adminRequest('POST', 'moderation/actions/'.$action.'/reverse', $login, ['reason' => self::REASON, 'report_id' => $case->id])
            ->assertOk()->assertJsonPath('data.directly_restricted', false);
        $this->assertSame('revoked', ModerationAction::findOrFail($action)->status);
        $this->assertSame($target->content, $target->fresh()->content);
        $this->assertSame(1, AuditLog::where('action', 'report.moderation_action_applied')->count());
        $this->workflow($login, $case, 'dismiss')->assertOk();
        $this->assertDatabaseCount('moderation_actions', 1);
    }

    public function test_account_actions_require_specific_permission_and_single_use_proof_even_for_receipt_replay(): void
    {
        [$ordinary, , $codes] = $this->createAdminWithTotp();
        [$super, , $rootCodes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($ordinary, $codes[0]);
        $root = $this->authenticate($super, $rootCodes[0]);
        [$case, $user] = $this->fixture('user');
        $this->workflow($login, $case, 'claim')->assertOk();
        $this->adminRequest('POST', 'reports/'.$case->id.'/actions', $login, ['action_type' => 'permanent_ban', 'reason' => self::REASON])->assertForbidden();
        $this->workflow($root, $case, 'assign', ['admin_id' => $super->id])->assertOk();
        $input = ['action_type' => 'permanent_ban', 'reason' => self::REASON];
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'permanent-report-001']);
        $this->adminRequest('POST', 'reports/'.$case->id.'/actions', $root, $input)->assertForbidden();
        $this->reauth($root, $rootCodes[1])->assertOk();
        $action = $this->adminRequest('POST', 'reports/'.$case->id.'/actions', $root, $input)->assertCreated()->json('data.moderation_action_id');
        $this->adminRequest('POST', 'reports/'.$case->id.'/actions', $root, $input)->assertForbidden();
        $this->reauth($root, $rootCodes[2])->assertOk();
        $this->adminRequest('POST', 'reports/'.$case->id.'/actions', $root, $input)->assertOk()->assertJsonPath('data.moderation_action_id', $action);
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'reverse-report-001']);
        $this->adminRequest('POST', 'moderation/actions/'.$action.'/reverse', $root, ['reason' => self::REASON])->assertForbidden();
        $this->reauth($root, $rootCodes[3])->assertOk();
        $this->adminRequest('POST', 'moderation/actions/'.$action.'/reverse', $root, ['reason' => self::REASON])->assertOk();
        $this->assertSame('active', $user->fresh()->account_status);
    }

    public function test_evidence_is_exact_target_and_audit_failure_discloses_nothing(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$case, $entry] = $this->fixture('entry');
        $sibling = Entry::factory()->create(['tracker_id' => $entry->tracker_id, 'content' => 'Sibling private sentinel.']);
        $this->workflow($login, $case, 'claim')->assertOk();
        $response = $this->adminRequest('GET', 'reports/'.$case->id.'/evidence', $login)->assertOk()->assertJsonPath('data.content.content', $entry->content);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        foreach ([$sibling->content, 'private/storage/sentinel', 'Private description sentinel.'] as $secret) {
            $this->assertStringNotContainsString($secret, $response->getContent());
        }
        AuditLog::creating(fn () => throw new \RuntimeException('Synthetic audit failure'));
        try {
            $response = $this->adminRequest('GET', 'reports/'.$case->id.'/evidence', $login)->assertStatus(500);
            $this->assertStringNotContainsString($entry->content, $response->getContent());
        } finally {
            AuditLog::flushEventListeners();
        }
        $actor->forceFill(['is_active' => false])->save();
        $this->adminRequest('GET', 'reports/'.$case->id.'/evidence', $login)->assertUnauthorized();
    }

    public function test_permissions_csrf_validation_and_throttling_are_enforced(): void
    {
        [$case] = $this->fixture();
        $this->adminRequest('GET', 'reports')->assertUnauthorized();
        [$actor, , $codes] = $this->createAdminWithTotp();
        $pending = $this->beginLogin($actor);
        $this->adminRequest('GET', 'reports', $pending)->assertUnauthorized();
        $login = $this->verifyCode($pending, $codes[0])->assertOk();
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->adminRequest('POST', 'reports/'.$case->id.'/claim')->assertStatus(419);
        $this->workflow($login, $case, 'claim')->assertOk();
        $this->workflow($login, $case, 'priority', ['priority' => 'extreme'])->assertUnprocessable();
        $this->workflow($login, $case, 'release', ['reason' => '  '])->assertUnprocessable();
        for ($index = 0; $index < 10; $index++) {
            $this->adminRequest('GET', 'reports/'.$case->id.'/evidence', $login)->assertOk();
        }
        $this->adminRequest('GET', 'reports/'.$case->id.'/evidence', $login)->assertStatus(429);
        config(['admin_permissions' => array_replace(config('admin_permissions'), ['reports.view' => false])]);
        $this->adminRequest('GET', 'reports', $login)->assertForbidden();
    }

    public function test_workflow_audit_failure_rolls_back_assignment_and_does_not_notify(): void
    {
        Notification::fake();
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$case] = $this->fixture();
        AuditLog::creating(fn () => throw new \RuntimeException('Synthetic audit failure'));
        try {
            $this->workflow($login, $case, 'claim')->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertNull($case->fresh()->assigned_to_admin_id);
        Notification::assertNothingSent();
    }

    public function test_account_warning_suspension_and_global_restoration_use_existing_state_rules(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$case, $user] = $this->fixture('user');
        $this->workflow($login, $case, 'claim')->assertOk();
        $this->adminRequest('POST', 'reports/'.$case->id.'/actions', $login, ['action_type' => 'warning', 'reason' => self::REASON])->assertCreated();
        $this->adminRequest('POST', 'moderation/actions/'.ModerationAction::firstOrFail()->id.'/reverse', $login, ['reason' => self::REASON])->assertConflict();
        $version = $user->fresh()->auth_version;
        $action = $this->adminRequest('POST', 'reports/'.$case->id.'/actions', $login,
            ['action_type' => 'temporary_suspension', 'duration_days' => 7, 'reason' => self::REASON])->assertCreated()->json('data.moderation_action_id');
        $this->assertSame('suspended', $user->fresh()->account_status);
        $this->assertGreaterThan($version, $user->fresh()->auth_version);
        $this->workflow($login, $case, 'resolve')->assertOk();
        $this->adminRequest('POST', 'moderation/actions/'.$action.'/reverse', $login, ['reason' => self::REASON])->assertOk();
        $this->assertSame('active', $user->fresh()->account_status);
        $this->assertSame('resolved', $case->fresh()->status);
        $this->assertSame(2, ModerationAction::where('report_id', $case->id)->count());
        $this->adminRequest('GET', 'moderation/actions/statistics?target_type=user', $login)->assertOk()
            ->assertJsonPath('data.total', 2)->assertJsonPath('data.warnings', 1)->assertJsonPath('data.effective_restrictions', 0)->assertJsonPath('data.revoked', 1);
        ModerationAction::forceCreate(['target_type' => 'user', 'target_id' => $user->id, 'report_id' => $case->id,
            'admin_id' => $actor->id, 'issuer_role' => 'admin', 'action_type' => 'suspend_account', 'reason' => self::REASON,
            'status' => 'revoked', 'starts_at' => now()->subDays(5), 'ends_at' => now()->addDay(), 'revoked_at' => now(),
            'revoked_by' => $actor->id, 'created_at' => now()->subDays(5)]);
        $this->adminRequest('GET', 'moderation/actions/statistics?created_from='.today()->toDateString().'&created_to='.today()->toDateString(), $login)
            ->assertOk()->assertJsonPath('data.applied_during_period', 2)->assertJsonPath('data.reversed_during_period', 2);
    }

    public function test_dispatcher_restricts_tracker_entry_and_comment_without_changing_original_content(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$entryCase, $entry, $owner] = $this->fixture('entry');
        $post = Post::factory()->published()->create(['user_id' => $owner->id, 'entry_id' => $entry->id]);
        $comment = Comment::factory()->create(['user_id' => $owner->id, 'post_id' => $post->id]);
        $cases = [[$entryCase, $entry], [Report::factory()->create(['reportable_type' => 'tracker', 'reportable_id' => $entry->tracker_id]), $entry->tracker],
            [Report::factory()->create(['reportable_type' => 'comment', 'reportable_id' => $comment->id]), $comment]];
        foreach ($cases as [$case, $target]) {
            $before = $target->fresh()->getRawOriginal();
            $this->workflow($login, $case, 'claim')->assertOk();
            $this->adminRequest('POST', 'reports/'.$case->id.'/actions', $login, ['action_type' => 'restrict_content', 'reason' => self::REASON])->assertCreated();
            $this->assertSame($before, $target->fresh()->getRawOriginal());
            $this->assertSame('under_review', $case->fresh()->status);
        }
        $this->assertSame(3, ModerationAction::count());
    }

    public function test_reported_messages_and_future_commerce_targets_are_metadata_only(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $message = Message::factory()->create(['content' => 'Reported private message sentinel.']);
        $sibling = Message::factory()->create(['conversation_id' => $message->conversation_id, 'sender_id' => $message->sender_id, 'content' => 'Unreported message sentinel.']);
        $product = Product::factory()->create();
        foreach (['message' => $message, 'product' => $product] as $type => $target) {
            $case = Report::factory()->create(['reportable_type' => $type, 'reportable_id' => $target->id]);
            $this->workflow($login, $case, 'claim')->assertOk();
            $response = $this->adminRequest('GET', 'reports/'.$case->id.'/evidence', $login)->assertOk()->assertJsonPath('data.access', 'metadata_only')->assertJsonPath('data.content', null);
            foreach ([$message->content, $sibling->content, 'conversation_id', 'sender_id'] as $secret) {
                $this->assertStringNotContainsString($secret, $response->getContent());
            }
            $this->adminRequest('POST', 'reports/'.$case->id.'/actions', $login, ['action_type' => 'restrict_content', 'reason' => self::REASON])->assertUnprocessable();
        }
        $this->assertSame(2, AuditLog::where('action', 'report.evidence_inspected')->count());
        $this->assertDatabaseCount('moderation_actions', 0);
    }

    public function test_missing_and_deleted_targets_fail_safely_and_history_remains_available(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$case, $post] = $this->fixture();
        $this->workflow($login, $case, 'claim')->assertOk();
        $post->delete();
        $this->adminRequest('GET', 'reports/'.$case->id.'/evidence', $login)->assertNotFound();
        $this->adminRequest('GET', 'reports/'.$case->id.'/history', $login)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->adminRequest('GET', 'reports/99999999', $login)->assertNotFound();
        $this->workflow($login, $case, 'resolve')->assertOk();
        $this->assertDatabaseHas('reports', ['id' => $case->id, 'status' => 'resolved']);
    }

    public function test_action_audit_rollback_and_changed_receipt_rejection_preserve_case_state(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$case] = $this->fixture();
        $this->workflow($login, $case, 'claim')->assertOk();
        AuditLog::creating(fn () => throw new \RuntimeException('Synthetic audit failure'));
        try {
            $this->adminRequest('POST', 'reports/'.$case->id.'/actions', $login, ['action_type' => 'restrict_content', 'reason' => self::REASON])->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertDatabaseCount('moderation_actions', 0);
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'workflow-priority-001']);
        $this->workflow($login, $case, 'priority', ['priority' => 'high'])->assertOk();
        $this->workflow($login, $case, 'priority', ['priority' => 'urgent'])->assertConflict();
        $this->assertSame('high', $case->fresh()->priority);
        $this->adminRequest('GET', 'moderation/actions?target_type=App\\Models\\Account\\User', $login)->assertUnprocessable();
    }

    public function test_inactive_reviewer_queue_is_super_only_and_reassignment_restores_operations(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        [$super, , $superCodes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $root = $this->authenticate($super, $superCodes[0]);
        [$case] = $this->fixture();
        $this->workflow($login, $case, 'claim')->assertOk();
        $actor->forceFill(['is_active' => false])->save();
        $this->adminRequest('GET', 'reports?inactive_reviewer=1', $root)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->workflow($root, $case, 'assign', ['admin_id' => $super->id])->assertOk();
        $this->adminRequest('GET', 'reports/'.$case->id.'/evidence', $root)->assertOk();
    }
}
