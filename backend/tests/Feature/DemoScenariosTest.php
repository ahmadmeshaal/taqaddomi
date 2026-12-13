<?php

namespace Tests\Feature;

use App\Models\Admin\Admin;
use App\Models\Commerce\Subscription;
use App\Services\Commerce\PlanConfiguration;
use Database\Seeders\Demo\Dataset;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class DemoScenariosTest extends AdminAuthTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['demo.database' => DB::connection()->getDriverName() === 'sqlite' ? 'taqaddomi_testing' : DB::connection()->getDatabaseName(), 'demo.size' => 'small', 'demo.reference' => '2026-12-07', 'demo.seed' => 1708]);
        Storage::fake('local');
    }

    public function test_target_guard_refuses_development_and_command_never_seeds_implicitly(): void
    {
        $this->artisan('demo:generate')->assertFailed();
        foreach (['local', 'production', 'demo'] as $environment) {
            $this->app->instance('env', $environment);
            $this->artisan('demo:generate', ['--confirm-database' => 'taqaddomi_demo', '--check-target' => true])->assertFailed();
        }
        $this->app->instance('env', 'local');
        $this->expectException(\RuntimeException::class);
        (new DemoSeeder)->run();
    }

    public function test_small_profile_integrity_and_actual_administrative_apis(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $original = $admin->fresh()->getRawOriginal();
        $this->seed(DemoSeeder::class);
        $this->assertSame($original, $admin->fresh()->getRawOriginal());
        $this->assertSame(1, Admin::superAdmins()->count());
        foreach (config('demo.counts') as $table => $counts) {
            $expected = $counts[0] + ($table === 'admins' ? 1 : 0);
            $this->assertSame($expected, DB::table($table)->count(), $table);
        }
        foreach (Subscription::with('plan')->get() as $subscription) {
            $this->assertTrue(app(PlanConfiguration::class)->validSnapshot($subscription));
        }
        $checks = [
            'minor privacy' => "SELECT id FROM users WHERE date_of_birth > '2008-12-07' AND account_visibility <> 'private'",
            'entry dates' => 'SELECT e.id FROM entries e JOIN trackers t ON e.tracker_id=t.id WHERE e.activity_date<t.start_date OR e.activity_date>e.original_local_date OR e.created_at<t.created_at OR e.created_at>=t.completed_at OR e.created_at>=t.archived_at',
            'one-level replies' => 'SELECT c.id FROM comments c JOIN comments p ON c.parent_id=p.id WHERE p.parent_id IS NOT NULL OR c.post_id<>p.post_id OR c.created_at<p.created_at',
            'subscription overlap' => 'SELECT a.id FROM subscriptions a JOIN subscriptions b ON a.user_id=b.user_id AND a.id<b.id WHERE a.starts_at<b.ends_at AND b.starts_at<a.ends_at',
            'receipt notification' => 'SELECT d.id FROM admin_broadcast_deliveries d LEFT JOIN notifications n ON n.id=d.notification_id WHERE n.id IS NULL OR n.notifiable_id<>d.user_id',
            'no runnable broadcasts' => "SELECT id FROM admin_broadcasts WHERE status IN ('pending','processing')",
            'version checksums' => "SELECT v.id FROM product_versions v JOIN media_assets m ON v.file_media_id=m.id WHERE v.status='approved' AND (v.approved_file_checksum IS NULL OR v.approved_file_checksum<>m.checksum)",
            'purchase versions' => 'SELECT p.id FROM purchases p JOIN product_versions v ON p.product_version_id=v.id WHERE p.price_at_purchase<>v.price OR p.currency<>v.currency OR p.is_demo<>1 OR p.purchased_at<v.reviewed_at',
            'appeals' => "SELECT a.id FROM account_appeals a JOIN moderation_actions m ON a.moderation_action_id=m.id WHERE a.user_id<>m.target_id OR (a.status='approved' AND m.status<>'revoked')",
            'escalated queue' => "SELECT id FROM reports WHERE escalated_at IS NOT NULL AND (status<>'pending' OR assigned_to_admin_id IS NOT NULL)",
            'message report participant' => "SELECT r.id FROM reports r JOIN messages m ON r.reportable_type='message' AND r.reportable_id=m.id LEFT JOIN conversation_participants p ON p.conversation_id=m.conversation_id AND p.user_id=r.reporter_id WHERE p.user_id IS NULL OR r.created_at<m.created_at",
            'minor commerce' => "SELECT s.id FROM subscriptions s JOIN users u ON s.user_id=u.id WHERE u.date_of_birth>'2008-12-07' OR u.account_visibility<>'public' OR u.email_verified_at IS NULL",
        ];
        foreach ($checks as $name => $sql) {
            $this->assertNull(DB::selectOne($sql.' LIMIT 1'), $name);
        }
        foreach (DB::table('media_assets')->get() as $asset) {
            $this->assertSame($asset->checksum, hash('sha256', Storage::disk('local')->get($asset->storage_path)));
        }
        $this->assertSame(0, DB::table('jobs')->count());
        Http::assertNothingSent();
        Queue::assertNothingPushed();
        $client = $this->authenticate($admin, $codes[0]);
        foreach (['dashboard/overview', 'dashboard/user-growth', 'dashboard/progress-activity', 'dashboard/engagement', 'dashboard/moderation', 'dashboard/creators', 'dashboard/marketplace', 'dashboard/subscriptions', 'dashboard/ai-usage', 'users/statistics', 'trackers/statistics', 'entries/statistics', 'posts/statistics', 'reports/statistics', 'creators/statistics', 'marketplace/products/statistics', 'subscriptions/statistics', 'ai/overview', 'notifications/statistics'] as $path) {
            $this->adminRequest('GET', $path, $client)->assertOk()->assertJsonPath('success', true);
        }
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Existing or partial dataset');
        (new DemoSeeder)->run();
    }

    public function test_reproducible_business_records_and_profile_validation(): void
    {
        $this->createAdminWithTotp(['role' => 'super_admin']);
        $fingerprint = function () {
            $result = [];
            foreach (['users' => ['username', 'full_name', 'bio', 'created_at'], 'trackers' => ['title', 'start_date', 'timezone'],
                'entries' => ['content', 'activity_date'], 'posts' => ['content'], 'ai_usage_logs' => ['request_id', 'feature_type', 'estimated_cost'],
                'notifications' => ['id', 'type', 'created_at'], 'messages' => ['content', 'created_at']] as $table => $columns) {
                $result[$table] = hash('sha256', DB::table($table)->orderBy('id')->get($columns)->toJson());
            }

            return $result;
        };
        DB::beginTransaction();
        $this->seed(DemoSeeder::class);
        $first = $fingerprint();
        DB::rollBack();
        $this->seed(DemoSeeder::class);
        $this->assertSame($first, $fingerprint());
        foreach (['small' => 50, 'standard' => 500, 'large' => 2000] as $profile => $users) {
            config(['demo.size' => $profile]);
            $this->assertSame($users, (new Dataset)->count('users'));
        }
        config(['demo.reference' => '2026-02-30']);
        $this->expectException(\InvalidArgumentException::class);
        new Dataset;
    }
}
