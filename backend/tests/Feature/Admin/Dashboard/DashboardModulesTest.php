<?php

namespace Tests\Feature\Admin\Dashboard;

use App\Models\Account\User;
use App\Models\AI\AiUsageLog;
use App\Models\Commerce\Plan;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Commerce\Purchase;
use App\Models\Commerce\Subscription;
use App\Models\Creator\CreatorApplication;
use App\Models\Creator\CreatorProfile;
use App\Models\Media\MediaAsset;
use App\Models\Moderation\Report;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class DashboardModulesTest extends AdminAuthTestCase
{
    public function test_marketplace_and_subscriptions_use_version_and_entitlement_records(): void
    {
        Storage::fake('local');
        [$super, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $client = $this->authenticate($super, $codes[0]);
        $yesterday = now()->subDay();
        $adult = User::factory()->create(['date_of_birth' => '1990-03-03', 'email_verified_at' => $yesterday]);
        $another = User::factory()->create(['date_of_birth' => '1991-03-03', 'email_verified_at' => $yesterday]);
        $teen = User::factory()->create(['date_of_birth' => now()->subYears(15), 'email_verified_at' => $yesterday]);
        $creator = CreatorProfile::factory()->create(['user_id' => $adult->id]);
        $product = Product::factory()->create(['creator_profile_id' => $creator->id, 'status' => 'published']);
        $file = MediaAsset::factory()->practiceDocument()->create(['uploaded_by' => $adult->id]);
        $edition = ProductVersion::factory()->approved()->create(['product_id' => $product->id, 'price' => '99.000', 'file_media_id' => $file->id]);
        ProductVersion::factory()->count(2)->sequence(['version_number' => 2], ['version_number' => 3])
            ->create(['product_id' => $product->id, 'status' => 'pending_review', 'submitted_at' => $yesterday, 'file_media_id' => $file->id]);
        Purchase::factory()->create(['buyer_id' => $adult->id, 'product_version_id' => $edition->id,
            'purchased_at' => $yesterday, 'price_at_purchase' => '1.235', 'currency' => 'JOD']);
        Purchase::factory()->create(['buyer_id' => $teen->id, 'product_version_id' => $edition->id,
            'purchased_at' => $yesterday, 'price_at_purchase' => '2.001', 'currency' => 'USD']);
        Purchase::factory()->create(['buyer_id' => $another->id, 'product_version_id' => $edition->id,
            'status' => 'revoked', 'revoked_at' => now(), 'purchased_at' => $yesterday, 'price_at_purchase' => '10.000']);

        $this->adminRequest('GET', 'dashboard/marketplace?period=last_7_days', $client)->assertOk()
            ->assertJsonPath('data.products.total', 1)->assertJsonPath('data.products.published_products', 1)
            ->assertJsonPath('data.products.awaiting_review', 1)->assertJsonPath('data.versions.approved', 1)
            ->assertJsonPath('data.demo_commerce.completed_purchases', 2)->assertJsonPath('data.demo_commerce.revoked_purchases', 1)
            ->assertJsonPath('data.demo_commerce.gross_demo_purchase_value.JOD', '1.235')
            ->assertJsonPath('data.demo_commerce.gross_demo_purchase_value.USD', '2.001')
            ->assertJsonPath('data.demo_commerce.is_simulated', true)->assertJsonPath('data.real_revenue.available', false);

        $plan = Plan::factory()->create(['slug' => 'premium-monthly']);
        Subscription::factory()->count(2)->create(['user_id' => $adult->id, 'plan_id' => $plan->id, 'starts_at' => $yesterday]);
        Subscription::factory()->create(['user_id' => $teen->id, 'plan_id' => $plan->id, 'starts_at' => $yesterday]);
        Subscription::factory()->create(['user_id' => $another->id, 'plan_id' => $plan->id, 'starts_at' => now()->addDays(2)]);
        Subscription::factory()->create(['user_id' => $another->id, 'plan_id' => $plan->id,
            'starts_at' => now()->subMonth(), 'ends_at' => $yesterday]);
        Subscription::factory()->cancelled()->create(['user_id' => $another->id, 'plan_id' => $plan->id]);

        $this->adminRequest('GET', 'dashboard/subscriptions', $client)->assertOk()
            ->assertJsonPath('data.summary.effective_subscription_records', 3)
            ->assertJsonPath('data.summary.effective_premium_subscriptions', 2)
            ->assertJsonPath('data.summary.effective_premium_subscribers', 1)
            ->assertJsonPath('data.summary.free_entitlement_users', 2)
            ->assertJsonPath('data.summary.expired_subscriptions', 1)->assertJsonPath('data.summary.cancelled_subscriptions', 1)
            ->assertJsonPath('data.real_recurring_revenue.available', false);
    }

    public function test_engagement_and_moderation_respect_visibility_and_case_cohorts(): void
    {
        [$super, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $client = $this->authenticate($super, $codes[0]);
        $past = now()->subDay();
        $user = User::factory()->create();
        $other = User::factory()->create();
        $tracker = Tracker::factory()->create(['user_id' => $user->id, 'visibility' => 'shared']);
        $entry = Entry::factory()->create(['tracker_id' => $tracker->id, 'visibility' => 'shared']);
        $standalone = Post::factory()->published()->create(['user_id' => $user->id, 'published_at' => $past]);
        Post::factory()->published()->create(['user_id' => $user->id, 'entry_id' => $entry->id, 'published_at' => $past]);
        Post::factory()->create(['user_id' => $user->id, 'status' => 'unpublished', 'unpublished_at' => $past]);
        Comment::factory()->create(['user_id' => $other->id, 'post_id' => $standalone->id, 'created_at' => $past]);
        Comment::factory()->create(['user_id' => $other->id, 'post_id' => $standalone->id, 'created_at' => $past, 'deleted_at' => now()]);
        DB::table('reactions')->insert(['user_id' => $other->id, 'post_id' => $standalone->id, 'type' => 'like', 'created_at' => $past]);
        DB::table('user_follows')->insert(['follower_id' => $other->id, 'following_id' => $user->id, 'status' => 'accepted', 'accepted_at' => $past]);

        $this->adminRequest('GET', 'dashboard/engagement', $client)->assertOk()
            ->assertJsonPath('data.summary.published_posts', 2)->assertJsonPath('data.summary.standalone_posts', 1)
            ->assertJsonPath('data.summary.entry_linked_posts', 1)->assertJsonPath('data.summary.comments_in_period', 1)
            ->assertJsonPath('data.reaction_type_distribution.0.type', 'like')->assertJsonPath('data.summary.accepted_user_follows', 1)
            ->assertJsonPath('data.messaging.available', false);

        foreach (['pending', 'under_review', 'resolved', 'dismissed'] as $status) {
            Report::factory()->create(['reporter_id' => $other->id, 'reportable_id' => $user->id,
                'reason' => 'spam', 'description' => 'fixture-private-evidence', 'priority' => 'urgent', 'status' => $status,
                'created_at' => $past, 'resolved_at' => $status === 'resolved' ? $past->copy()->addHours(3) : null]);
        }
        $response = $this->adminRequest('GET', 'dashboard/moderation?period=last_7_days', $client)->assertOk()
            ->assertJsonPath('data.pending_reports', 1)->assertJsonPath('data.under_review_reports', 1)
            ->assertJsonPath('data.resolved_reports', 1)->assertJsonPath('data.dismissed_reports', 1)
            ->assertJsonPath('data.urgent_reports', 2)->assertJsonPath('data.reason_distribution.0.count', 4);
        $this->assertEquals(25, $response->json('data.resolution_rate'));
        $this->assertEquals(3, $response->json('data.average_resolution_time_hours'));
        $this->assertStringNotContainsString('fixture-private-evidence', $response->getContent());
    }

    public function test_creator_and_ai_aggregates_and_recent_queues_are_permission_aware(): void
    {
        Http::fake();
        [$super, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        [$admin, , $ordinaryCodes] = $this->createAdminWithTotp();
        $this->travelTo(Carbon::parse('2026-12-05 12:00:00', 'UTC'));
        $client = $this->authenticate($super, $codes[0]);
        $ordinary = $this->authenticate($admin, $ordinaryCodes[0]);
        $past = now()->subHours(2);
        $users = User::factory()->count(4)->create(['created_at' => $past]);
        CreatorProfile::factory()->make(['user_id' => $users[0]->id, 'status' => 'active', 'approved_at' => $past])->save();
        CreatorProfile::factory()->make(['user_id' => $users[1]->id, 'status' => 'suspended', 'approved_at' => $past])->save();
        foreach (['approved', 'rejected', 'pending', 'withdrawn'] as $i => $status) {
            CreatorApplication::factory()->create(['user_id' => $users[$i]->id, 'status' => $status, 'created_at' => $past,
                'reviewed_at' => in_array($status, ['approved', 'rejected']) ? $past : null]);
        }

        $this->adminRequest('GET', 'dashboard/creators?period=today', $client)->assertOk()
            ->assertJsonPath('data.summary.active_creators', 1)->assertJsonPath('data.summary.suspended_creators', 1)
            ->assertJsonPath('data.applications.pending_applications', 1)->assertJsonPath('data.summary.approval_rate', 50);
        $this->adminRequest('GET', 'dashboard/creators?period=last_month', $client)->assertOk()->assertJsonPath('data.summary.approval_rate', null);
        AiUsageLog::factory()->create(['user_id' => $users[0]->id, 'created_at' => $past, 'provider' => 'synthetic', 'status' => 'completed',
            'feature_type' => 'progress_analysis', 'input_tokens' => 100, 'output_tokens' => 13, 'estimated_cost' => '0.001235', 'cost_currency' => 'USD']);
        AiUsageLog::factory()->create(['user_id' => $users[0]->id, 'created_at' => $past, 'provider' => 'gemini', 'status' => 'failed',
            'feature_type' => 'writing_assistant', 'input_tokens' => null, 'output_tokens' => null, 'estimated_cost' => null, 'cost_currency' => null]);
        $this->adminRequest('GET', 'dashboard/ai-usage', $client)->assertOk()
            ->assertJsonPath('data.summary.requests_in_period', 2)->assertJsonPath('data.summary.failed', 1)
            ->assertJsonPath('data.summary.unknown_cost_requests', 1)->assertJsonPath('data.summary.recorded_input_tokens', 100)
            ->assertJsonPath('data.estimated_costs.synthetic_by_currency.USD', '0.001235')
            ->assertJsonPath('data.estimated_costs.non_synthetic_requests', 1);
        $this->adminRequest('GET', 'dashboard/ai-usage', $ordinary)->assertForbidden();
        $this->adminRequest('GET', 'dashboard/marketplace', $ordinary)->assertForbidden();
        Http::assertNothingSent();

        Report::factory()->create(['created_at' => $past->copy()->addHour(), 'status' => 'pending', 'priority' => 'urgent']);
        $events = $this->adminRequest('GET', 'dashboard/recent-activity?limit=50', $client)->assertOk()->json('data.items');
        $this->assertSame('report_submitted', $events[0]['type']);
        $this->assertContains('creator_application_reviewed', array_column($events, 'type'));
        $this->adminRequest('GET', 'dashboard/recent-activity?limit=1', $ordinary)->assertOk()->assertJsonCount(1, 'data.items');
        $this->adminRequest('GET', 'dashboard/recent-activity?limit=51', $client)->assertUnprocessable();
        $ordinaryEvents = $this->adminRequest('GET', 'dashboard/recent-activity?limit=50', $ordinary)->assertOk()->json('data.items');
        $this->assertNotContains('creator_application_submitted', array_column($ordinaryEvents, 'type'));
        $queues = $this->adminRequest('GET', 'dashboard/attention-required', $client)->assertOk()->json('data.items');
        $queues = array_column($queues, 'count', 'key');
        $this->assertSame(1, $queues['urgent_reports']);
        $this->assertSame(1, $queues['pending_creator_applications']);
        $this->assertSame(1, $queues['failed_ai_requests']);
        $ordinaryQueues = $this->adminRequest('GET', 'dashboard/attention-required', $ordinary)->assertOk()->json('data.items');
        $this->assertSame(['urgent_reports', 'pending_reports', 'unassigned_reports', 'escalated_reports', 'pending_appeals'], array_column($ordinaryQueues, 'key'));
        $this->assertDatabaseCount('creator_applications', 4);
        $this->assertDatabaseCount('ai_usage_logs', 2);
    }
}
