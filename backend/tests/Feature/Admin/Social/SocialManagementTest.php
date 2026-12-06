<?php

namespace Tests\Feature\Admin\Social;

use App\Models\Account\User;
use App\Models\Admin\AuditLog;
use App\Models\Media\MediaAsset;
use App\Models\Media\PostMedia;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Notifications\AccountModerationNotification;
use App\Services\Admin\ModerationContentAccess;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class SocialManagementTest extends AdminAuthTestCase
{
    private function adult(array $fields = []): User
    {
        return User::factory()->create($fields + ['date_of_birth' => '1990-01-01', 'account_visibility' => 'public', 'account_status' => 'active']);
    }

    private function fixture(): array
    {
        $owner = $this->adult();
        $post = Post::factory()->published()->create(['user_id' => $owner->id]);
        $comment = Comment::factory()->create(['user_id' => $owner->id, 'post_id' => $post->id]);
        $reply = Comment::factory()->create(['user_id' => $owner->id, 'post_id' => $post->id, 'parent_id' => $comment->id]);

        return [$owner, $post, $comment, $reply];
    }

    public function test_all_sixteen_routes_work_with_scoped_projections(): void
    {
        Notification::fake();
        [$actor,,$codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [,$post,$comment] = $this->fixture();
        foreach (['posts', 'posts/statistics', 'posts/'.$post->id, 'posts/'.$post->id.'/comments', 'posts/'.$post->id.'/reactions',
            'posts/'.$post->id.'/media', 'posts/'.$post->id.'/moderation-history', 'comments', 'comments/statistics',
            'comments/'.$comment->id, 'comments/'.$comment->id.'/replies', 'comments/'.$comment->id.'/moderation-history'] as $path) {
            $this->adminRequest('GET', $path, $login)->assertOk();
        }
        $this->adminRequest('GET', 'posts/statistics', $login)->assertOk()->assertJsonPath('data.total_retained', 1)->assertJsonPath('data.standalone', 1);
        $this->adminRequest('GET', 'comments/statistics', $login)->assertOk()->assertJsonPath('data.total_retained', 2)->assertJsonPath('data.replies', 1);
        foreach (['posts' => $post, 'comments' => $comment] as $kind => $model) {
            $input = ['reason' => 'Verified community policy violation.'];
            $first = $this->adminRequest('POST', $kind.'/'.$model->id.'/restrict', $login, $input)->assertOk()->assertJsonPath('data.directly_restricted', true);
            $this->adminRequest('POST', $kind.'/'.$model->id.'/restore', $login, $input + ['moderation_action_id' => $first->json('data.moderation_action_id')])->assertOk();
        }
        $this->adminRequest('GET', 'posts?per_page=101', $login)->assertUnprocessable();
        $this->adminRequest('GET', 'comments?search=private-text', $login)->assertUnprocessable();
        $this->adminRequest('GET', 'posts?sort_by=content', $login)->assertUnprocessable();
        $this->adminRequest('GET', 'comments?user_id=1', $login)->assertUnprocessable();
    }

    public function test_private_minor_and_unpublished_content_is_absent_before_pagination(): void
    {
        [$actor,,$codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        foreach ([['account_visibility' => 'private'], ['date_of_birth' => today()->subYears(15)->toDateString()]] as $fields) {
            $owner = $this->adult($fields);
            $post = Post::factory()->published()->create(['user_id' => $owner->id]);
            $comment = Comment::factory()->create(['user_id' => $owner->id, 'post_id' => $post->id]);
            $this->adminRequest('GET', 'posts?search='.$post->id, $login)->assertOk()->assertJsonPath('data.pagination.total', 0);
            $this->adminRequest('GET', 'comments?search='.$comment->id, $login)->assertOk()->assertJsonPath('data.pagination.total', 0);
            $this->adminRequest('GET', 'posts/'.$post->id, $login)->assertOk()->assertJsonPath('data.content', null);
            $this->adminRequest('GET', 'comments/'.$comment->id, $login)->assertOk()->assertJsonPath('data.content', null);
            $this->adminRequest('GET', 'posts/'.$post->id.'/comments', $login)->assertNotFound();
            $this->adminRequest('GET', 'posts/'.$post->id.'/reactions', $login)->assertNotFound();
        }
        [$owner,$public] = $this->fixture();
        $minor = $this->adult(['date_of_birth' => today()->subYears(14)->toDateString()]);
        $privateComment = Comment::factory()->create(['user_id' => $minor->id, 'post_id' => $public->id]);
        $this->adminRequest('GET', 'posts/'.$public->id.'/comments', $login)->assertOk()->assertJsonPath('data.pagination.total', 2);
        $this->adminRequest('GET', 'comments/'.$privateComment->id, $login)->assertOk()->assertJsonPath('data.content', null);
        $unpublished = Post::factory()->create(['user_id' => $owner->id]);
        $this->adminRequest('GET', 'posts/'.$unpublished->id, $login)->assertOk()->assertJsonPath('data.content_access', 'metadata_only');
    }

    public function test_linked_post_report_cannot_disclose_private_source_or_siblings(): void
    {
        [$actor,,$codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        $owner = $this->adult();
        $tracker = Tracker::factory()->create(['user_id' => $owner->id, 'visibility' => 'private']);
        $entry = Entry::factory()->create(['tracker_id' => $tracker->id, 'content' => 'Synthetic private progress evidence.', 'visibility' => 'private']);
        $post = Post::factory()->published()->create(['user_id' => $owner->id, 'entry_id' => $entry->id, 'content' => 'Reported caption only.']);
        $comment = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $owner->id]);
        $report = Report::factory()->create(['reportable_type' => 'post', 'reportable_id' => $post->id, 'status' => 'under_review', 'assigned_to_admin_id' => $actor->id, 'reviewed_by' => null]);
        $response = $this->adminRequest('GET', 'posts/'.$post->id.'?report_id='.$report->id, $login)->assertOk()
            ->assertJsonPath('data.content_access', 'report_scoped_content')->assertJsonPath('data.content', 'Reported caption only.');
        $this->assertStringNotContainsString($entry->content, $response->getContent());
        $this->adminRequest('GET', 'entries/'.$entry->id.'?report_id='.$report->id, $login)->assertNotFound();
        $this->adminRequest('GET', 'comments/'.$comment->id.'?report_id='.$report->id, $login)->assertNotFound();
        $this->adminRequest('GET', 'posts/'.$post->id.'/comments?report_id='.$report->id, $login)->assertNotFound();
        AuditLog::creating(fn () => throw new \RuntimeException('Forced audit failure'));
        try {
            $this->adminRequest('GET', 'posts/'.$post->id.'?report_id='.$report->id, $login)->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
    }

    public function test_restrictions_preserve_rows_engagement_and_source_progress(): void
    {
        Notification::fake();
        [$actor,,$codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$owner,$post,$comment,$reply] = $this->fixture();
        $tracker = Tracker::factory()->create(['user_id' => $owner->id, 'visibility' => 'shared']);
        $entry = Entry::factory()->create(['tracker_id' => $tracker->id, 'visibility' => 'shared']);
        $post->entry_id = $entry->id;
        $post->save();
        DB::table('reactions')->insert(['user_id' => $owner->id, 'post_id' => $post->id, 'type' => 'cheer', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('saved_posts')->insert(['user_id' => $owner->id, 'post_id' => $post->id, 'created_at' => now(), 'updated_at' => now()]);
        $originalPost = $post->fresh()->getRawOriginal();
        $originalEntry = $entry->fresh()->getRawOriginal();
        $input = ['reason' => 'Verified community policy violation.'];
        $parent = $this->adminRequest('POST', 'posts/'.$post->id.'/restrict', $login, $input)->assertOk();
        $this->adminRequest('GET', 'comments?post_id='.$post->id, $login)->assertOk()->assertJsonPath('data.pagination.total', 0);
        $child = $this->adminRequest('POST', 'comments/'.$comment->id.'/restrict', $login, $input)->assertOk();
        $this->adminRequest('GET', 'posts/'.$post->id.'/comments', $login)->assertNotFound();
        $this->adminRequest('POST', 'comments/'.$comment->id.'/restore', $login, $input + ['moderation_action_id' => $child->json('data.moderation_action_id')])->assertOk()->assertJsonPath('data.restricted', true);
        $this->assertSame($originalPost, $post->fresh()->getRawOriginal());
        $this->assertSame($originalEntry, $entry->fresh()->getRawOriginal());
        $this->assertDatabaseCount('reactions', 1);
        $this->assertDatabaseCount('saved_posts', 1);
        $this->adminRequest('POST', 'posts/'.$post->id.'/restore', $login, $input + ['moderation_action_id' => $parent->json('data.moderation_action_id')])->assertOk();
        $access = app(ModerationContentAccess::class);
        $this->assertTrue($access->publicContent($reply->fresh()));
        ModerationAction::forceCreate(['target_type' => 'entry', 'target_id' => $entry->id, 'action_type' => $access::RESTRICTION, 'status' => 'active', 'issuer_role' => 'admin', 'admin_id' => $actor->id, 'reason' => 'Source fixture restriction.', 'starts_at' => now()]);
        $this->assertFalse($access->publicContent($post->fresh()));
        $this->adminRequest('GET', 'posts/'.$post->id, $login)->assertOk()->assertJsonPath('data.content', null);
    }

    public function test_deleted_parents_preserve_tombstones_and_malformed_replies_fail_closed(): void
    {
        [$actor,,$codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$owner,$post,$root,$reply] = $this->fixture();
        $root->delete();
        $this->adminRequest('GET', 'comments/'.$root->id, $login)->assertOk()->assertJsonPath('data.is_deleted', true)->assertJsonPath('data.content', null);
        $this->adminRequest('GET', 'comments/'.$reply->id, $login)->assertOk()->assertJsonPath('data.content_access', 'public_content');
        $this->adminRequest('POST', 'comments/'.$root->id.'/restrict', $login, ['reason' => 'Deleted resource fixture operation.'])->assertStatus(409);
        $nested = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $owner->id, 'parent_id' => $reply->id]);
        $this->adminRequest('GET', 'comments/'.$nested->id, $login)->assertNotFound();
        $other = Post::factory()->published()->create(['user_id' => $owner->id]);
        $cross = Comment::factory()->create(['post_id' => $other->id, 'user_id' => $owner->id, 'parent_id' => $reply->id]);
        $this->adminRequest('GET', 'comments/'.$cross->id, $login)->assertNotFound();
        $self = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $owner->id]);
        $self->parent_id = $self->id;
        $self->save();
        $this->adminRequest('GET', 'comments/'.$self->id, $login)->assertNotFound();
    }

    public function test_private_comment_report_is_exact_and_audit_failure_rolls_back_mutations(): void
    {
        Notification::fake();
        [$actor,,$codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [,$post] = $this->fixture();
        $private = $this->adult(['account_visibility' => 'private']);
        $comment = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $private->id]);
        $report = Report::factory()->create(['reportable_type' => 'comment', 'reportable_id' => $comment->id, 'status' => 'under_review', 'assigned_to_admin_id' => $actor->id, 'reviewed_by' => $actor->id]);
        $input = ['reason' => 'Verified community policy violation.'];
        $this->adminRequest('POST', 'comments/'.$comment->id.'/restrict', $login, $input)->assertForbidden();
        $this->adminRequest('GET', 'comments/'.$comment->id.'?report_id='.$report->id, $login)->assertOk()->assertJsonPath('data.content', $comment->content);
        AuditLog::creating(fn () => throw new \RuntimeException('Forced audit failure'));
        try {
            $this->adminRequest('POST', 'comments/'.$comment->id.'/restrict', $login, $input + ['report_id' => $report->id])->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertDatabaseCount('moderation_actions', 0);
        $report->status = 'resolved';
        $report->save();
        $this->adminRequest('GET', 'comments/'.$comment->id.'?report_id='.$report->id, $login)->assertNotFound();
    }

    public function test_media_and_reactions_are_aggregate_allowlists(): void
    {
        [$actor,,$codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$owner,$post] = $this->fixture();
        $asset = MediaAsset::factory()->create();
        PostMedia::forceCreate(['post_id' => $post->id, 'media_asset_id' => $asset->id, 'sort_order' => 0]);
        DB::table('reactions')->insert(['user_id' => $owner->id, 'post_id' => $post->id, 'type' => 'cheer', 'created_at' => now(), 'updated_at' => now()]);
        $this->adminRequest('GET', 'posts/'.$post->id.'/reactions', $login)->assertOk()->assertJsonPath('data.total_reactions', 1)->assertJsonCount(5, 'data.distribution');
        $media = $this->adminRequest('GET', 'posts/'.$post->id.'/media', $login)->assertOk();
        foreach (['storage_path', 'original_filename', 'external_url', 'storage_disk'] as $field) {
            $this->assertStringNotContainsString($field, $media->getContent());
        }
    }

    public function test_guests_pending_and_missing_permissions_are_denied(): void
    {
        foreach (['posts', 'comments'] as $path) {
            $this->adminRequest('GET', $path)->assertUnauthorized();
        }
        [$actor,,$codes] = $this->createAdminWithTotp();
        $pending = $this->beginLogin($actor);
        $this->adminRequest('GET', 'posts', $pending)->assertUnauthorized();
        $this->adminRequest('GET', 'comments', $pending)->assertUnauthorized();
        $login = $this->verifyCode($pending, $codes[0])->assertOk();
        $catalog = config('admin_permissions');
        $catalog['posts.view_moderation'] = false;
        $catalog['comments.moderate'] = false;
        config(['admin_permissions' => $catalog]);
        $this->adminRequest('GET', 'posts', $login)->assertForbidden();
        [,, $comment] = $this->fixture();
        $this->adminRequest('POST', 'comments/'.$comment->id.'/restrict', $login, ['reason' => 'Permission denial fixture.'])->assertForbidden();
    }

    public function test_csrf_receipts_and_notifications_are_scoped_to_actor_and_target(): void
    {
        Notification::fake();
        [$actor,,$codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [$owner,$post,$comment] = $this->fixture();
        $input = ['reason' => 'Verified community policy violation.'];
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $cookies = [self::ADMIN_COOKIE => $login->getCookie(self::ADMIN_COOKIE, false)->getValue()];
        foreach (['posts/'.$post->id, 'comments/'.$comment->id] as $path) {
            $this->call('POST', '/api/v1/admin/'.$path.'/restrict', cookies: $cookies,
                server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => 'invalid'])->assertStatus(419);
        }
        $this->assertDatabaseCount('moderation_actions', 0);
        $send = fn ($path, $data) => $this->call('POST', '/api/v1/admin/'.$path.'/restrict', cookies: $cookies,
            server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $login->json('data.csrf_token'),
                'HTTP_IDEMPOTENCY_KEY' => 'social-fixture-retry'], content: json_encode($data));
        $first = $send('posts/'.$post->id, $input)->assertOk();
        $send('posts/'.$post->id, $input)->assertOk()->assertJsonPath('data.moderation_action_id', $first->json('data.moderation_action_id'));
        $send('posts/'.$post->id, ['reason' => 'Different request under the same key.'])->assertStatus(409);
        $second = $send('comments/'.$comment->id, $input)->assertOk();
        $this->assertNotSame($first->json('data.moderation_action_id'), $second->json('data.moderation_action_id'));
        $this->assertDatabaseCount('content_moderation_requests', 2);
        Notification::assertSentToTimes($owner, AccountModerationNotification::class, 2);
        $this->assertStringNotContainsString($post->content, DB::table('content_moderation_requests')->get()->toJson());
    }

    public function test_higher_authority_reversal_and_parent_reply_restrictions_remain_independent(): void
    {
        Notification::fake();
        [$super,,$superCodes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        [$admin,,$adminCodes] = $this->createAdminWithTotp();
        $superLogin = $this->authenticate($super, $superCodes[0]);
        $adminLogin = $this->authenticate($admin, $adminCodes[0]);
        [,$post,$comment,$reply] = $this->fixture();
        $input = ['reason' => 'Verified community policy violation.'];
        $parent = $this->adminRequest('POST', 'comments/'.$comment->id.'/restrict', $superLogin, $input)->assertOk();
        $this->adminRequest('GET', 'comments?post_id='.$post->id, $superLogin)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->assertFalse(app(ModerationContentAccess::class)->publicContent($reply->fresh()));
        $this->adminRequest('GET', 'comments/'.$comment->id.'/replies', $superLogin)->assertNotFound();
        $child = $this->adminRequest('POST', 'comments/'.$reply->id.'/restrict', $adminLogin, $input)->assertOk();
        $restore = $input + ['moderation_action_id' => $parent->json('data.moderation_action_id')];
        $this->adminRequest('POST', 'comments/'.$comment->id.'/restore', $adminLogin, $restore)->assertForbidden();
        $this->adminRequest('POST', 'comments/'.$comment->id.'/restore', $superLogin, $restore)->assertForbidden();
        $this->reauth($superLogin, $superCodes[1])->assertOk();
        $this->adminRequest('POST', 'comments/'.$comment->id.'/restore', $superLogin, $restore)->assertOk();
        $this->assertTrue(app(ModerationContentAccess::class)->restricted($reply->fresh()));
        $this->adminRequest('POST', 'comments/'.$reply->id.'/restore', $adminLogin, $input + ['moderation_action_id' => $child->json('data.moderation_action_id')])->assertOk();
        $this->assertTrue(app(ModerationContentAccess::class)->publicContent($reply->fresh()));
    }

    public function test_post_audit_failure_rolls_back_and_listing_queries_remain_bounded(): void
    {
        Notification::fake();
        [$actor,,$codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($actor, $codes[0]);
        [,$post] = $this->fixture();
        AuditLog::creating(fn () => throw new \RuntimeException('Forced audit failure'));
        try {
            $this->adminRequest('POST', 'posts/'.$post->id.'/restrict', $login, ['reason' => 'Verified community policy violation.'])->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertDatabaseCount('moderation_actions', 0);
        DB::enableQueryLog();
        $this->adminRequest('GET', 'comments', $login)->assertOk();
        $first = count(DB::getQueryLog());
        DB::disableQueryLog();
        for ($i = 0; $i < 5; $i++) {
            $this->fixture();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->adminRequest('GET', 'comments', $login)->assertOk();
        $this->assertLessThanOrEqual($first + 1, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }
}
