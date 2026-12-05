<?php

namespace Tests\Feature;

use App\Models\Account\User;
use App\Models\Account\UserIdentity;
use App\Models\Account\UsernameRegistry;
use App\Models\Account\UserSetting;
use App\Models\Admin\Admin;
use App\Models\Admin\AuditLog;
use App\Models\Admin\SystemSetting;
use App\Models\AI\AiInsight;
use App\Models\AI\AiUsageLog;
use App\Models\Commerce\Plan;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Commerce\Purchase;
use App\Models\Commerce\Subscription;
use App\Models\Creator\Book;
use App\Models\Creator\BookChapter;
use App\Models\Creator\CreatorApplication;
use App\Models\Creator\CreatorProfile;
use App\Models\Media\EntryMedia;
use App\Models\Media\MediaAsset;
use App\Models\Media\PostMedia;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Moderation\AccountAppeal;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Security\SecurityEvent;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Social\UserFollow;
use App\Models\Tracking\Category;
use App\Models\Tracking\Entry;
use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Reminder;
use App\Models\Tracking\Tag;
use App\Models\Tracking\Tracker;
use App\Models\Tracking\TrackerStatusEvent;
use Carbon\CarbonImmutable;
use Database\Seeders\CoreSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $db = DB::connection();
        if (! app()->environment('testing') || ! preg_match('/^taqaddomi_(testing|prompt08_test_[a-f0-9]{10})$/D', $db->getDatabaseName())) {
            $this->markTestSkipped('Use a dedicated migrated test schema.');
        }
        $this->assertSame($db->getDatabaseName(), DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        config(['demo.database' => $db->getDatabaseName(), 'demo.size' => 'small', 'demo.reference' => '2026-12-05']);
        Http::preventStrayRequests();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        if ($this->app && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_core_is_repeatable_and_preserves_edits_and_claimed_names(): void
    {
        User::factory()->create(['username' => 'support']);
        $this->seed(CoreSeeder::class);
        Category::where('slug', 'reading')->update(['is_active' => false, 'name_en' => 'Edited']);
        SystemSetting::where('key', 'registration.enabled')->firstOrFail()->update(['value' => false]);
        $this->seed(CoreSeeder::class);
        $this->assertDatabaseMissing('username_registry', ['username' => 'support', 'status' => 'blocked']);
        $this->assertDatabaseHas('categories', ['slug' => 'reading', 'name_en' => 'Edited', 'is_active' => false]);
        $this->assertSame(12, Category::count());
        $this->assertSame(30, DB::table('tags')->count());
        $this->assertSame(2, DB::table('plans')->count());
        $this->assertDatabaseHas('plans', ['slug' => 'free', 'price' => '0.000']);
        $this->assertFalse(SystemSetting::where('key', 'registration.enabled')->sole()->value);
        $this->assertSame(10, SystemSetting::where('key', 'media.max_image_size_mb')->sole()->value);
        $this->assertSame('private', User::factory()->minor()->publicAccount()->make()->account_visibility);
        $this->assertSame('private', User::factory()->unverified()->publicAccount()->make()->account_visibility);
    }

    public function test_factories_discover_models_and_create_valid_rows(): void
    {
        foreach ([
            User::class,
            Admin::class,
            Category::class,
            Tag::class,
            Tracker::class,
            HabitRuleVersion::class,
            TrackerStatusEvent::class,
            Entry::class,
            MediaAsset::class,
            UserFollow::class,
            Post::class,
            Comment::class,
            Conversation::class,
            Message::class,
            AiInsight::class,
            AiUsageLog::class,
            Plan::class,
            Subscription::class,
            CreatorApplication::class,
            CreatorProfile::class,
            Book::class,
            BookChapter::class,
            Product::class,
            ProductVersion::class,
            Purchase::class,
            Report::class,
            ModerationAction::class,
            AccountAppeal::class,
            Reminder::class,
        ] as $model) {
            $factory = $model::factory();
            $this->assertSame($model, $factory->modelName());
            $this->assertTrue($factory->create()->exists, $model);
        }
        $purchase = Purchase::firstOrFail();
        $this->assertSame('approved', $purchase->productVersion->status);
        $this->assertSame('published', $purchase->productVersion->product->status);
        $this->assertTrue(Storage::disk('local')->exists($purchase->productVersion->fileMedia->storage_path));
    }

    public function test_weekly_progress_counts_distinct_owners(): void
    {
        $start = CarbonImmutable::parse('2026-11-29 00:00:00', 'UTC');
        $trackers = Tracker::factory()->count(3)->create(['start_date' => $start->subDays(10)]);
        foreach ([[0, 0], [0, 1], [1, 3], [2, -1]] as [$owner, $offset]) {
            $day = $start->addDays($offset);
            Entry::factory()->create(['tracker_id' => $trackers[$owner]->id, 'activity_date' => $day,
                'original_local_date' => $day, 'created_at' => $day]);
        }
        $this->assertSame(2, Tracker::whereHas('entries', fn ($q) => $q->where('created_at', '>=', $start)
            ->where('created_at', '<', $start->addWeek()))->distinct()->count('user_id'));
    }

    public function test_demo_refuses_unauthorized_targets_and_production(): void
    {
        foreach (['production', 'testing'] as $environment) {
            $this->app->instance('env', $environment);
            if ($environment === 'testing') {
                config(['demo.database' => 'taqaddomi']);
            }
            try {
                (new DemoSeeder)->run();
                $this->fail('Unsafe execution was accepted.');
            } catch (RuntimeException $error) {
                $this->assertStringContainsString('isolated database', $error->getMessage());
            } finally {
                $this->app->instance('env', 'testing');
            }
        }
        $this->assertSame(0, User::count());
    }

    public function test_connected_demo_and_repeat_protection(): void
    {
        $owner = Admin::factory()->create(['role' => 'super_admin']);
        $original = $owner->fresh()->getRawOriginal();
        $this->seed(DemoSeeder::class);
        $this->assertSame($original, $owner->fresh()->getRawOriginal());
        $this->assertSame(1, Admin::superAdmins()->count());
        foreach (config('demo.counts') as $table => [$expected]) {
            $query = DB::table($table);
            if ($table === 'admins') {
                $query->where('role', 'admin');
            }
            $this->assertSame($expected, $query->count(), $table);
        }

        $violations = [
            'account setup' => "SELECT u.id FROM users u LEFT JOIN user_settings s ON s.user_id=u.id LEFT JOIN username_registry r ON r.user_id=u.id AND r.username=u.username WHERE s.id IS NULL OR r.username IS NULL OR (u.account_visibility='public' AND (u.email_verified_at IS NULL OR u.date_of_birth > '2008-12-05'))",
            'rule owners' => "SELECT h.id FROM habit_rule_versions h JOIN trackers t ON t.id=h.tracker_id WHERE t.type<>'habit'",
            'rule overlap' => 'SELECT a.id FROM habit_rule_versions a JOIN habit_rule_versions b ON a.tracker_id=b.tracker_id AND a.effective_from<b.effective_from WHERE a.effective_to IS NULL OR a.effective_to>b.effective_from',
            'open habit rules' => "SELECT t.id FROM trackers t LEFT JOIN habit_rule_versions h ON t.id=h.tracker_id AND h.effective_to IS NULL WHERE t.type='habit' GROUP BY t.id HAVING COUNT(h.id)<>1",
            'entry calendar' => 'SELECT e.id FROM entries e JOIN trackers t ON t.id=e.tracker_id WHERE e.activity_date<t.start_date OR e.activity_date>e.original_local_date OR (e.streak_eligible=1 AND e.activity_date<>e.original_local_date) OR e.created_at>=t.completed_at OR e.created_at>=t.archived_at',
            'lifecycle' => "SELECT t.id FROM trackers t WHERE (SELECT s.new_status FROM tracker_status_events s WHERE s.tracker_id=t.id ORDER BY s.occurred_at DESC LIMIT 1) <> IF(t.archived_at IS NULL,t.status,CONCAT('archived_',t.status))",
            'linked posts' => "SELECT p.id FROM posts p JOIN entries e ON e.id=p.entry_id JOIN trackers t ON t.id=e.tracker_id WHERE p.user_id<>t.user_id OR (p.status='published' AND (e.visibility<>'shared' OR t.visibility<>'shared'))",
            'post eligibility' => "SELECT p.id FROM posts p JOIN users u ON u.id=p.user_id WHERE p.status='published' AND (u.email_verified_at IS NULL OR u.account_status<>'active')",
            'reply parent' => 'SELECT c.id FROM comments c JOIN comments p ON p.id=c.parent_id WHERE p.parent_id IS NOT NULL OR p.post_id<>c.post_id',
            'blocked follows' => 'SELECT f.id FROM user_follows f JOIN blocks b ON (f.follower_id=b.blocker_id AND f.following_id=b.blocked_id) OR (f.following_id=b.blocker_id AND f.follower_id=b.blocked_id)',
            'conversation membership' => 'SELECT c.id FROM conversations c LEFT JOIN conversation_participants p ON p.conversation_id=c.id GROUP BY c.id HAVING COUNT(p.user_id)<>2',
            'sender' => 'SELECT m.id FROM messages m LEFT JOIN conversation_participants p ON p.user_id=m.sender_id AND p.conversation_id=m.conversation_id WHERE p.user_id IS NULL',
            'read marker' => 'SELECT m.id FROM messages m JOIN conversation_participants p ON m.id=p.last_read_message_id WHERE m.conversation_id<>p.conversation_id',
            'message requests' => "SELECT c.id FROM conversations c JOIN messages m ON c.id=m.conversation_id WHERE c.status<>'accepted' GROUP BY c.id HAVING COUNT(*)<>1",
            'message payload' => "SELECT id FROM messages WHERE (type='image')<>(media_asset_id IS NOT NULL) OR (type='shared_post')<>(shared_post_id IS NOT NULL) OR (type='shared_tracker')<>(shared_tracker_id IS NOT NULL) OR (type IN ('text','link') AND content IS NULL)",
            'participant eligibility' => "SELECT u.id FROM conversation_participants p JOIN users u ON u.id=p.user_id WHERE u.email_verified_at IS NULL OR u.date_of_birth>'2008-12-05'",
            'creator approval' => "SELECT p.id FROM creator_profiles p JOIN users u ON u.id=p.user_id LEFT JOIN creator_applications a ON a.user_id=p.user_id AND a.status='approved' WHERE a.id IS NULL OR u.email_verified_at IS NULL OR u.date_of_birth>'2008-12-05'",
            'published edition' => "SELECT p.id FROM products p LEFT JOIN product_versions v ON p.id=v.product_id AND v.status='approved' WHERE p.status='published' AND v.id IS NULL",
            'purchase safety' => "SELECT s.id FROM purchases s JOIN product_versions v ON v.id=s.product_version_id JOIN products p ON p.id=v.product_id JOIN creator_profiles c ON c.id=p.creator_profile_id WHERE s.is_demo<>1 OR s.buyer_id=c.user_id OR s.price_at_purchase<>v.price OR s.currency<>v.currency OR v.status<>'approved' OR s.purchased_at<v.reviewed_at",
            'subscription overlap' => 'SELECT a.id FROM subscriptions a JOIN subscriptions b ON a.user_id=b.user_id AND a.id<b.id WHERE a.starts_at<b.ends_at AND b.starts_at<a.ends_at',
            'affected appellant' => "SELECT a.id FROM account_appeals a JOIN moderation_actions m ON a.moderation_action_id=m.id WHERE a.user_id<>m.target_id OR (a.status='approved' AND m.status<>'revoked')",
            'active sanctions' => "SELECT u.id FROM users u WHERE u.account_status IN ('suspended','banned') AND NOT EXISTS (SELECT 1 FROM moderation_actions a WHERE a.target_type='user' AND a.target_id=u.id AND a.status='active' AND a.action_type=IF(u.account_status='banned','ban_account','suspend_account'))",
            'entry media' => 'SELECT id FROM entry_media WHERE (media_asset_id IS NULL)=(external_url IS NULL)',
            'post media' => 'SELECT id FROM post_media WHERE (media_asset_id IS NULL)=(external_url IS NULL)',
        ];
        foreach ($violations as $label => $sql) {
            $this->assertNull(DB::selectOne($sql.' LIMIT 1'), $label);
        }
        foreach (DB::table('media_assets')->where('processing_status', 'ready')->get() as $media) {
            $disk = Storage::disk('local');
            $this->assertSame($media->size_bytes, $disk->size($media->storage_path));
            $this->assertSame($media->checksum, hash('sha256', $disk->get($media->storage_path)));
        }
        $thread = Conversation::with(['latestMessage.sender', 'participants'])->accepted()->firstOrFail();
        $this->assertTrue($thread->participants->contains($thread->latestMessage->sender));
        $this->assertNotNull($thread->participants->first()->pivot->joined_at);
        $this->assertNotNull(Report::with('reportable')->firstOrFail()->reportable);
        $this->assertNotNull(Product::published()->firstOrFail()->latestApprovedVersion->fileMedia);
        $this->assertSame([0, 1, 2], Book::firstOrFail()->chapters()->pluck('sort_order')->all());
        $this->assertTrue(Tracker::active()->exists());
        $this->assertTrue(Tracker::completed()->exists());
        $this->assertTrue(Tracker::archived()->exists());
        // Exercise eager loading with real rows so incorrect foreign or pivot keys fail on MariaDB.
        foreach ([
            User::class => ['identities', 'settings', 'usernameRecords', 'dataExports', 'securityEvents', 'avatarMedia', 'coverMedia', 'mediaAssets', 'trackers', 'interests', 'followedTrackers', 'posts', 'comments', 'followers', 'following', 'followerRelationships', 'followingRelationships', 'reactedPosts', 'savedPosts', 'blockedUsers', 'blockedByUsers', 'conversations', 'sentMessages', 'aiInsights', 'aiUsageLogs', 'subscriptions', 'creatorApplications', 'creatorProfile', 'purchases', 'reminders', 'submittedReports', 'accountAppeals'],
            Admin::class => ['twoFactor', 'securityEvents', 'auditLogs', 'updatedSettings', 'reviewedCreatorApplications', 'reviewedProductVersions', 'reviewedReports', 'moderationActions', 'revokedModerationActions', 'reviewedAppeals'],
            UserIdentity::class => ['user'],
            UserSetting::class => ['user'],
            UsernameRegistry::class => ['user'],
            SecurityEvent::class => ['user', 'admin'],
            Category::class => ['trackers', 'interestedUsers'],
            Tag::class => ['trackers'],
            Tracker::class => ['user', 'category', 'coverMedia', 'tags', 'entries', 'habitRules', 'statusEvents', 'followers', 'reminders', 'aiInsights', 'books'],
            HabitRuleVersion::class => ['tracker'],
            TrackerStatusEvent::class => ['tracker'],
            Entry::class => ['tracker', 'attachments', 'post'],
            MediaAsset::class => ['uploader', 'entryAttachments', 'postAttachments', 'messageAttachments'],
            EntryMedia::class => ['entry', 'mediaAsset'],
            UserFollow::class => ['follower', 'followedUser'],
            Post::class => ['author', 'entry', 'attachments', 'comments', 'rootComments', 'reactedUsers', 'savedByUsers', 'sharedMessages'],
            PostMedia::class => ['post', 'mediaAsset'],
            Comment::class => ['author', 'post', 'parent', 'replies'],
            Conversation::class => ['creator', 'recipient', 'participants', 'messages', 'latestMessage'],
            Message::class => ['conversation', 'sender', 'mediaAsset', 'sharedPost', 'sharedTracker'],
            AiInsight::class => ['user', 'tracker'],
            AiUsageLog::class => ['user'],
            Plan::class => ['subscriptions'],
            Subscription::class => ['user', 'plan'],
            CreatorApplication::class => ['user', 'reviewer'],
            CreatorProfile::class => ['user', 'books', 'products'],
            Book::class => ['creatorProfile', 'sourceTracker', 'chapters', 'coverMedia', 'pdfMedia', 'products'],
            BookChapter::class => ['book'],
            Product::class => ['creatorProfile', 'book', 'coverMedia', 'versions', 'latestApprovedVersion'],
            ProductVersion::class => ['product', 'fileMedia', 'coverMedia', 'reviewer', 'purchases'],
            Purchase::class => ['buyer', 'productVersion'],
            Reminder::class => ['user', 'tracker'],
            Report::class => ['reporter', 'reviewer', 'reportable', 'moderationActions'],
            ModerationAction::class => ['report', 'admin', 'revokedBy', 'target', 'appeals'],
            AccountAppeal::class => ['user', 'moderationAction', 'reviewer'],
            AuditLog::class => ['actor'],
            SystemSetting::class => ['updatedBy'],
        ] as $model => $relations) {
            $this->assertNotNull($model::with($relations)->first(), $model);
        }
        Http::assertNothingSent();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Existing or partial dataset');
        (new DemoSeeder)->run();
    }
}
