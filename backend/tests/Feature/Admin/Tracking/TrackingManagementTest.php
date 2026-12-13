<?php

namespace Tests\Feature\Admin\Tracking;

use App\Models\Account\User;
use App\Models\Admin\AuditLog;
use App\Models\Media\EntryMedia;
use App\Models\Media\MediaAsset;
use App\Models\Moderation\Report;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Tracker;
use App\Models\Tracking\TrackerStatusEvent;
use App\Services\Admin\ModerationContentAccess;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class TrackingManagementTest extends AdminAuthTestCase
{
    private function fixture(array $owner = [], array $tracker = [], array $entry = []): array
    {
        $user = User::factory()->create($owner + ['date_of_birth' => '1990-01-01', 'account_visibility' => 'public', 'account_status' => 'active']);
        $parent = Tracker::factory()->create($tracker + ['user_id' => $user->id, 'visibility' => 'shared']);
        $child = Entry::factory()->create($entry + ['tracker_id' => $parent->id, 'visibility' => 'shared']);

        return [$user, $parent, $child];
    }

    public function test_all_read_routes_use_safe_projections_and_permissions(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($admin, $codes[0]);
        [, $tracker, $entry] = $this->fixture();
        foreach (['trackers', 'trackers/statistics', 'trackers/'.$tracker->id, 'trackers/'.$tracker->id.'/entries',
            'trackers/'.$tracker->id.'/lifecycle-history', 'trackers/'.$tracker->id.'/moderation-history',
            'entries', 'entries/statistics', 'entries/'.$entry->id, 'entries/'.$entry->id.'/media', 'entries/'.$entry->id.'/moderation-history'] as $path) {
            $this->adminRequest('GET', $path, $login)->assertOk();
        }
        $habit = Tracker::factory()->create(['user_id' => $tracker->user_id, 'type' => 'habit', 'visibility' => 'shared']);
        $this->adminRequest('GET', 'trackers/'.$habit->id.'/habit-rules', $login)->assertOk();
        $this->adminRequest('GET', 'trackers?sort_by=password', $login)->assertUnprocessable();
        $this->adminRequest('GET', 'entries?per_page=101', $login)->assertUnprocessable();
        $this->adminRequest('GET', 'trackers')->assertUnauthorized();
    }

    public function test_private_parent_child_minor_and_unknown_age_do_not_expose_content_or_timelines(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($admin, $codes[0]);
        foreach ([['account_visibility' => 'private'], ['date_of_birth' => today()->subYears(15)->toDateString()]] as $owner) {
            [, $tracker, $entry] = $this->fixture($owner);
            foreach (['trackers/'.$tracker->id, 'entries/'.$entry->id] as $path) {
                $response = $this->adminRequest('GET', $path, $login)->assertOk()->assertJsonPath('data.content_access', 'metadata_only');
                $this->assertStringNotContainsString($entry->content, $response->getContent());
                $this->assertStringNotContainsString($tracker->title, $response->getContent());
            }
            $this->adminRequest('GET', 'trackers/'.$tracker->id.'/entries', $login)->assertNotFound();
            $this->adminRequest('GET', 'entries/'.$entry->id.'/media', $login)->assertNotFound();
            $this->adminRequest('GET', 'entries?tracker_id='.$tracker->id, $login)->assertOk()->assertJsonPath('data.pagination.total', 0);
        }
        [, $tracker, $entry] = $this->fixture([], [], ['visibility' => 'private']);
        $this->adminRequest('GET', 'entries/'.$entry->id, $login)->assertOk()->assertJsonPath('data.title', null);
        $tracker->visibility = 'private';
        $tracker->save();
        $entry->visibility = 'shared';
        $entry->save();
        $this->adminRequest('GET', 'entries/'.$entry->id, $login)->assertOk()->assertJsonPath('data.content_access', 'metadata_only');
    }

    public function test_report_access_is_exact_scoped_and_mandatory_audit_precedes_disclosure(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($admin, $codes[0]);
        [, $tracker, $entry] = $this->fixture([], ['visibility' => 'private']);
        $report = Report::factory()->create(['reportable_type' => 'entry', 'reportable_id' => $entry->id, 'status' => 'under_review', 'assigned_to_admin_id' => $admin->id, 'reviewed_by' => null]);
        $this->adminRequest('GET', 'entries/'.$entry->id.'?report_id='.$report->id, $login)->assertOk()
            ->assertJsonPath('data.content_access', 'report_scoped_content')->assertJsonPath('data.content', $entry->content);
        $this->adminRequest('GET', 'trackers/'.$tracker->id.'?report_id='.$report->id, $login)->assertNotFound();
        $sibling = Entry::factory()->create(['tracker_id' => $tracker->id]);
        $this->adminRequest('GET', 'entries/'.$sibling->id.'?report_id='.$report->id, $login)->assertNotFound();
        AuditLog::creating(fn () => throw new \RuntimeException('Forced audit failure'));
        try {
            $this->adminRequest('GET', 'entries/'.$entry->id.'?report_id='.$report->id, $login)->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
    }

    public function test_restriction_and_restoration_preserve_progress_and_parent_inheritance(): void
    {
        Notification::fake();
        [$admin, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($admin, $codes[0]);
        [, $tracker, $entry] = $this->fixture();
        $originalTracker = $tracker->fresh()->getRawOriginal();
        $originalEntry = $entry->fresh()->getRawOriginal();
        $input = ['reason' => 'Verified community policy violation.'];
        $restricted = $this->adminRequest('POST', 'entries/'.$entry->id.'/restrict', $login, $input)->assertOk()->assertJsonPath('data.restricted', true);
        $this->adminRequest('POST', 'entries/'.$entry->id.'/restrict', $login, $input)->assertOk();
        $this->assertSame(1, DB::table('moderation_actions')->where('target_type', 'entry')->count());
        $this->adminRequest('POST', 'trackers/'.$tracker->id.'/restrict', $login, $input)->assertOk();
        $this->adminRequest('POST', 'entries/'.$entry->id.'/restore', $login, $input + ['moderation_action_id' => $restricted->json('data.moderation_action_id')])
            ->assertOk()->assertJsonPath('data.restricted', true);
        $this->assertSame($originalTracker, $tracker->fresh()->getRawOriginal());
        $this->assertSame($originalEntry, $entry->fresh()->getRawOriginal());
        $action = DB::table('moderation_actions')->where('target_type', 'tracker')->first();
        $this->adminRequest('POST', 'trackers/'.$tracker->id.'/restore', $login, $input + ['moderation_action_id' => $action->id])->assertOk();
        $this->assertFalse(app(ModerationContentAccess::class)->restricted($entry->fresh()));
    }

    public function test_private_moderation_needs_context_and_audit_failure_rolls_back(): void
    {
        Notification::fake();
        [$admin, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($admin, $codes[0]);
        [, $tracker, $entry] = $this->fixture([], ['visibility' => 'private']);
        $input = ['reason' => 'Verified community policy violation.'];
        $this->adminRequest('POST', 'entries/'.$entry->id.'/restrict', $login, $input)->assertForbidden();
        $report = Report::factory()->create(['reportable_type' => 'entry', 'reportable_id' => $entry->id, 'status' => 'under_review', 'assigned_to_admin_id' => $admin->id, 'reviewed_by' => null]);
        AuditLog::creating(fn () => throw new \RuntimeException('Forced audit failure'));
        try {
            $this->adminRequest('POST', 'entries/'.$entry->id.'/restrict', $login, $input + ['report_id' => $report->id])->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertDatabaseCount('moderation_actions', 0);
        $this->adminRequest('POST', 'entries/'.$entry->id.'/restrict', $login, $input + ['report_id' => $report->id])->assertOk();
    }

    public function test_csrf_receipts_and_linked_source_restrictions(): void
    {
        Notification::fake();
        [$admin, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($admin, $codes[0]);
        [, $tracker, $entry] = $this->fixture();
        $post = Post::factory()->create(['user_id' => $tracker->user_id, 'entry_id' => $entry->id,
            'status' => 'published', 'published_at' => now(), 'unpublished_at' => null]);
        $access = app(ModerationContentAccess::class);
        $this->assertTrue($access->linkedPostEligible($post));
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        foreach (['trackers/'.$tracker->id, 'entries/'.$entry->id] as $path) {
            $this->call('POST', '/api/v1/admin/'.$path.'/restrict', cookies: [self::ADMIN_COOKIE => $login->getCookie(self::ADMIN_COOKIE, false)->getValue()],
                server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => 'invalid'])->assertStatus(419);
        }
        $this->assertDatabaseCount('moderation_actions', 0);
        $csrf = $login->json('data.csrf_token');
        $cookies = [self::ADMIN_COOKIE => $login->getCookie(self::ADMIN_COOKIE, false)->getValue()];
        $input = ['reason' => 'Verified community policy violation.'];
        $send = fn ($body) => $this->call('POST', '/api/v1/admin/entries/'.$entry->id.'/restrict', cookies: $cookies,
            server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $csrf,
                'HTTP_IDEMPOTENCY_KEY' => 'entry-retry-fixture'], content: json_encode($body));
        $first = $send($input)->assertOk();
        $send($input)->assertOk()->assertJsonPath('data.moderation_action_id', $first->json('data.moderation_action_id'));
        $send(['reason' => 'Different moderation request content.'])->assertStatus(409);
        $this->assertDatabaseCount('moderation_actions', 1);
        $this->assertFalse($access->linkedPostEligible($post->fresh()));
        $this->assertStringNotContainsString($entry->content, DB::table('content_moderation_requests')->value('response'));
    }

    public function test_super_admin_issued_restrictions_require_fresh_proof_and_cannot_be_reversed_by_admin(): void
    {
        Notification::fake();
        [$super, , $superCodes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        [$admin, , $adminCodes] = $this->createAdminWithTotp();
        $superLogin = $this->authenticate($super, $superCodes[0]);
        $adminLogin = $this->authenticate($admin, $adminCodes[0]);
        [, $tracker] = $this->fixture();
        $input = ['reason' => 'Verified community policy violation.'];
        $action = $this->adminRequest('POST', 'trackers/'.$tracker->id.'/restrict', $superLogin, $input)->assertOk()->json('data.moderation_action_id');
        $restore = $input + ['moderation_action_id' => $action];
        $this->adminRequest('POST', 'trackers/'.$tracker->id.'/restore', $adminLogin, $restore)->assertForbidden();
        $this->adminRequest('POST', 'trackers/'.$tracker->id.'/restore', $superLogin, $restore)->assertForbidden();
        $this->reauth($superLogin, $superCodes[1])->assertOk();
        $this->adminRequest('POST', 'trackers/'.$tracker->id.'/restore', $superLogin, $restore)->assertOk();
    }

    public function test_media_is_allowlisted_and_missing_age_classification_fails_closed(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($admin, $codes[0]);
        [$owner, $tracker, $entry] = $this->fixture();
        $asset = MediaAsset::factory()->create();
        EntryMedia::forceCreate(['entry_id' => $entry->id, 'media_asset_id' => $asset->id, 'external_url' => null]);
        $response = $this->adminRequest('GET', 'entries/'.$entry->id.'/media', $login)->assertOk();
        foreach (['storage_path', 'storage_disk', 'original_filename', 'external_url'] as $field) {
            $this->assertStringNotContainsString($field, $response->getContent());
        }
        $owner->setRawAttributes(['id' => $owner->id, 'account_visibility' => 'public', 'account_status' => 'active']);
        $tracker->setRelation('user', $owner);
        $this->assertFalse(app(ModerationContentAccess::class)->publicContent($tracker));
    }

    public function test_listing_queries_are_bounded_and_private_text_search_is_rejected(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($admin, $codes[0]);
        [, $tracker] = $this->fixture();
        DB::enableQueryLog();
        $this->adminRequest('GET', 'trackers', $login)->assertOk();
        $first = count(DB::getQueryLog());
        DB::disableQueryLog();
        for ($i = 0; $i < 5; $i++) {
            $this->fixture();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->adminRequest('GET', 'trackers', $login)->assertOk();
        $this->assertLessThanOrEqual($first + 1, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $this->adminRequest('GET', 'trackers?search='.urlencode($tracker->title), $login)->assertUnprocessable();
        $this->adminRequest('GET', 'entries?owner_id='.$tracker->user_id, $login)->assertUnprocessable();
    }

    public function test_actual_lifecycle_and_habit_rule_history_survive_moderation(): void
    {
        Notification::fake();
        [$admin, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($admin, $codes[0]);
        [, $tracker] = $this->fixture([], ['type' => 'habit', 'status' => 'completed', 'archived_at' => now()]);
        $event = TrackerStatusEvent::factory()->create(['tracker_id' => $tracker->id,
            'old_status' => 'active', 'new_status' => 'completed']);
        $rule = HabitRuleVersion::factory()->create(['tracker_id' => $tracker->id,
            'effective_from' => today()->subDay(), 'effective_to' => null]);
        $before = $rule->fresh()->getRawOriginal();
        $this->adminRequest('GET', 'trackers/'.$tracker->id.'/lifecycle-history', $login)->assertOk()
            ->assertJsonPath('data.items.0.old_status', 'active');
        $this->adminRequest('GET', 'trackers/'.$tracker->id.'/habit-rules', $login)->assertOk()
            ->assertJsonPath('data.items.0.is_current', true);
        $this->adminRequest('POST', 'trackers/'.$tracker->id.'/restrict', $login,
            ['reason' => 'Verified community policy violation.'])->assertOk();
        $this->assertSame($before, $rule->fresh()->getRawOriginal());
        $this->assertSame('completed', $tracker->fresh()->status);
        $this->assertNotNull($tracker->fresh()->archived_at);
        $this->assertDatabaseHas('tracker_status_events', ['id' => $event->id, 'old_status' => 'active', 'new_status' => 'completed']);
    }
}
