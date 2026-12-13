<?php

namespace Tests\Feature\Admin\Commerce;

use App\Models\Account\User;
use App\Models\Commerce\Plan;
use App\Models\Commerce\Subscription;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SubscriptionMigrationTest extends TestCase
{
    public function test_upgrade_does_not_fabricate_legacy_terms_and_rollback_preserves_original_rows(): void
    {
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $migration = require database_path('migrations/2026_12_06_220000_add_subscription_terms_snapshot.php');
        $migration->down();
        $usersBefore = User::count();
        $plansBefore = Plan::count();
        $user = User::factory()->create();
        $plan = Plan::factory()->create();
        $subscription = Subscription::factory()->create(['user_id' => $user->id, 'plan_id' => $plan->id]);
        $original = [$plan->fresh()->getRawOriginal(), $subscription->fresh()->getRawOriginal()];
        try {
            $migration->up();
            foreach ($original[1] as $field => $value) {
                $this->assertSame($value, $subscription->fresh()->getRawOriginal($field));
            }
            $this->assertNull($subscription->fresh()->terms_snapshot);
            $this->assertNull($subscription->fresh()->terms_captured_at);
            $this->assertSame($original[0], $plan->fresh()->getRawOriginal());
            $migration->down();
            $this->assertSame($original, [$plan->fresh()->getRawOriginal(), $subscription->fresh()->getRawOriginal()]);
            $migration->up();
            $this->assertNull($subscription->fresh()->terms_snapshot);
        } finally {
            if (! Schema::hasColumn('subscriptions', 'terms_snapshot')) {
                $migration->up();
            }
            $subscription->delete();
            $user->delete();
            $plan->delete();
            $this->assertSame($usersBefore, User::count());
            $this->assertSame($plansBefore, Plan::count());
        }
    }
}
