<?php

namespace Tests\Feature;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Commerce\Subscription;
use App\Models\Commerce\Plan;
use App\Models\Creator\CreatorProfile;
use App\Models\Media\MediaAsset;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DomainModelTest extends TestCase
{
    public function test_sensitive_fields_and_age_boundaries(): void
    {
        $this->assertFalse((new Admin)->isFillable('role'));
        $this->assertFalse((new Entry)->isFillable('streak_eligible'));
        foreach ([[new User, 'date_of_birth'], [new Admin, 'password'], [new AdminTwoFactor, 'encrypted_secret'],
            [new AdminTwoFactor, 'recovery_code_hashes'], [new MediaAsset, 'storage_path']] as [$model, $field]) {
            $this->assertContains($field, $model->getHidden());
        }
        $this->assertFalse((new User)->isAdult());
        $this->assertTrue((new User(['date_of_birth' => today()->subYears(18)]))->isAdult());
        $this->assertFalse((new User(['date_of_birth' => today()->subYears(18)->addDay()]))->isAdult());
        $this->expectException(\InvalidArgumentException::class);
        $report = new Report;
        $report->reportable_type = 'admin';
    }

    public function test_relationships_and_effective_time_boundaries(): void
    {
        $db = DB::connection();
        if (!app()->environment('testing') || !preg_match('/^taqaddomi_(testing|prompt\d+_test_[a-f0-9]{10})$/D', $db->getDatabaseName())) {
            $this->markTestSkipped('Requires a dedicated migrated MariaDB test database.');
        }
        $this->assertSame($db->getDatabaseName(), DB::selectOne('SELECT DATABASE() AS db')->db);
        $db->beginTransaction();
        try {
            $owner = User::factory()->create();
            $reader = User::factory()->create();
            $tracker = Tracker::forceCreate(['user_id' => $owner->id, 'title' => 'Notebook', 'type' => 'journey',
                'start_date' => today(), 'timezone' => 'UTC']);
            $this->assertTrue($owner->trackers()->sole()->user->is($owner));
            \App\Models\Social\UserFollow::forceCreate(['following_id' => $reader->id, 'follower_id' => $owner->id, 'status' => 'pending']);
            $this->assertSame(0, $owner->following()->count());
            $owner->followingRelationships()->update(['status' => 'accepted']);
            $this->assertTrue($reader->followers()->sole()->is($owner));
            $post = Post::forceCreate(['user_id' => $owner->id, 'content' => 'Fixture']);
            $post->reactedUsers()->attach($reader, ['type' => 'cheer']);
            $this->assertSame('cheer', $reader->reactedPosts()->sole()->pivot->type);
            $comment = Comment::forceCreate(['post_id' => $post->id, 'user_id' => $reader->id, 'content' => 'Fixture']);
            $comment->delete();
            $this->assertSame(0, $post->comments()->count());
            $report = Report::forceCreate(['reporter_id' => $reader->id, 'reportable_type' => 'post', 'reportable_id' => $post->id, 'reason' => 'other']);
            $this->assertTrue($report->load('reportable')->reportable->is($post));
            $end = now()->microsecond(0);
            $action = ModerationAction::forceCreate(['target_type' => 'user', 'target_id' => $owner->id,
                'action_type' => 'restrict_posting', 'reason' => 'Fixture', 'ends_at' => $end]);
            $this->assertTrue($action->target->is($owner));
            $this->assertTrue(ModerationAction::whereKey($action)->effectiveAt($end->copy()->subSecond())->exists());
            $this->assertFalse(ModerationAction::whereKey($action)->effectiveAt($end)->exists());
            $plan = Plan::forceCreate(['name' => 'Fixture', 'slug' => 'model-test', 'currency' => 'JOD',
                'billing_period' => 'monthly', 'feature_limits' => []]);
            $sub = Subscription::forceCreate(['plan_id' => $plan->id, 'user_id' => $owner->id,
                'starts_at' => $end->copy()->subMonth(), 'ends_at' => $end]);
            $this->assertTrue($plan->subscriptions()->effectiveAt($end->copy()->subSecond())->sole()->is($sub));
            $this->assertFalse($plan->subscriptions()->effectiveAt($end)->exists());
            $creator = CreatorProfile::forceCreate(['user_id' => $owner->id, 'expertise' => 'Writing',
                'public_author_name' => 'Fixture', 'approved_at' => now()]);
            $product = Product::forceCreate(['creator_profile_id' => $creator->id, 'title' => 'Fixture', 'description' => 'Test', 'type' => 'book']);
            $file = MediaAsset::forceCreate(['uploaded_by' => $owner->id, 'storage_path' => 'model-test', 'mime_type' => 'text/plain', 'size_bytes' => 1]);
            foreach (['approved', 'pending_review', 'rejected'] as $i => $status) {
                ProductVersion::forceCreate(['product_id' => $product->id, 'file_media_id' => $file->id,
                    'version_number' => $i + 1, 'title_snapshot' => 'Fixture', 'description_snapshot' => 'Test',
                    'price' => '2.500', 'currency' => 'JOD', 'status' => $status]);
            }
            $version = $product->load('latestApprovedVersion')->latestApprovedVersion;
            $this->assertSame(1, $version->version_number);
            $this->assertSame('2.500', $version->price);
            $this->assertTrue($file->is($version->fileMedia));
        } finally {
            $db->rollBack();
        }
    }
}
