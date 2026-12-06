<?php

namespace Tests\Feature\Admin\Commerce;

use App\Models\Account\User;
use App\Models\Admin\AuditLog;
use App\Models\Admin\SystemSetting;
use App\Models\Commerce\Plan;
use App\Models\Commerce\Subscription;
use App\Models\Creator\CreatorProfile;
use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Tracker;
use App\Services\Commerce\SubscriptionEntitlements;
use Database\Seeders\Core\PlanSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class PlansSubscriptionsTest extends AdminAuthTestCase
{
    private const REASON = 'Authorized synthetic demo entitlement decision.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);
        SystemSetting::firstOrCreate(['key' => 'commerce.demo_enabled'], ['value' => true]);
    }

    private function login(): array
    {
        [$actor, $secret, $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);

        return [$this->authenticate($actor, $codes[0]), $codes, $actor];
    }

    private function write($client, string $path, array $input = [], string $method = 'POST')
    {
        return $this->adminRequest($method, $path, $client, $input + ['reason' => self::REASON]);
    }

    private function grant($client, array $codes, User $user, int $proof = 1): Subscription
    {
        $this->reauth($client, $codes[$proof])->assertOk();
        $id = $this->write($client, 'subscriptions', ['user_id' => $user->id, 'plan_id' => Plan::where('slug', 'premium-monthly')->value('id')])->assertOk()->json('data.id');

        return Subscription::findOrFail($id);
    }

    public function test_all_read_routes_are_bounded_authorized_and_expose_only_commercial_metadata(): void
    {
        [$client, $codes] = $this->login();
        $user = User::factory()->create(['email' => 'private-subscription-sentinel@example.test']);
        $subscription = $this->grant($client, $codes, $user);
        foreach (['plans', 'plans/statistics', 'plans/'.$subscription->plan_id, 'subscriptions', 'subscriptions/statistics',
            'subscriptions/'.$subscription->id, 'subscriptions/'.$subscription->id.'/history', 'users/'.$user->id.'/subscription'] as $path) {
            $response = $this->adminRequest('GET', $path, $client)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
            $this->assertStringNotContainsString($user->email, $response->getContent());
            $this->assertStringNotContainsString('password', $response->getContent());
        }
        $this->adminRequest('GET', 'subscriptions?user_id='.$user->id.'&plan_slug=premium-monthly&is_demo=1&temporal_status=current&per_page=1', $client)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.effective_entitlement', true);
        foreach (['plans?per_page=101', 'subscriptions?sort_by=password', 'plans?search=private', 'subscriptions?from=2026-12-10&to=2026-12-01'] as $path) {
            $this->adminRequest('GET', $path, $client)->assertUnprocessable();
        }
    }

    public function test_plan_creation_normalizes_stable_tier_identity_and_all_writes_consume_proof(): void
    {
        [$client, $codes] = $this->login();
        $input = ['name' => 'Premium Yearly', 'slug' => ' Premium Yearly ', 'price' => '49.9', 'currency' => 'JOD', 'billing_period' => 'yearly',
            'feature_limits' => Plan::where('slug', 'premium-monthly')->first()->feature_limits];
        $this->write($client, 'plans', $input)->assertForbidden();
        $this->reauth($client, $codes[1])->assertOk();
        $id = $this->write($client, 'plans', $input)->assertOk()->assertJsonPath('data.slug', 'premium-yearly')->assertJsonPath('data.price', '49.900')->json('data.id');
        $this->write($client, 'plans/'.$id, ['name' => 'Renamed'], 'PATCH')->assertForbidden();
        $this->reauth($client, $codes[2])->assertOk();
        $this->write($client, 'plans/'.$id, ['name' => 'Premium Annual'], 'PATCH')->assertOk();
        $this->reauth($client, $codes[3])->assertOk();
        $this->write($client, 'plans/'.$id.'/deactivate')->assertOk()->assertJsonPath('data.is_active', false);
        $this->reauth($client, $codes[4])->assertOk();
        $this->write($client, 'plans/'.$id.'/activate')->assertOk()->assertJsonPath('data.is_active', true);
        $this->reauth($client, $codes[5])->assertOk();
        $this->write($client, 'plans', $input)->assertConflict();
        $this->write($client, 'plans/'.$id, ['slug' => 'free'], 'PATCH')->assertUnprocessable();
        $this->write($client, 'plans', $input + ['unregistered_feature' => true])->assertUnprocessable();
        $this->assertSame('4.990', Plan::where('slug', 'premium-monthly')->first()->price);
    }

    public function test_free_fallback_and_explicit_feature_limits_cannot_be_invalidated(): void
    {
        [$client, $codes] = $this->login();
        $free = Plan::free()->firstOrFail();
        $before = $free->getRawOriginal();
        $this->reauth($client, $codes[1])->assertOk();
        foreach ([['price' => '1.000'], ['billing_period' => 'monthly'], ['is_active' => false], ['currency' => 'USD'], ['price' => 1.25],
            ['feature_limits' => $free->feature_limits + ['unlimited_ai' => true]], ['feature_limits' => ['advanced_analytics' => true]]] as $input) {
            $this->write($client, 'plans/'.$free->id, $input, 'PATCH')->assertUnprocessable();
        }
        $this->write($client, 'plans/'.$free->id.'/deactivate')->assertConflict();
        $limits = $free->feature_limits;
        $limits['ai_writing'] = ['limit' => -1, 'period' => 'month'];
        $this->write($client, 'plans/'.$free->id, ['feature_limits' => $limits], 'PATCH')->assertUnprocessable();
        $limits['ai_writing'] = ['limit' => '100', 'period' => 'month'];
        $this->write($client, 'plans/'.$free->id, ['feature_limits' => $limits], 'PATCH')->assertUnprocessable();
        $limits['ai_writing'] = ['limit' => 100, 'period' => 'year'];
        $this->write($client, 'plans/'.$free->id, ['feature_limits' => $limits], 'PATCH')->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->write($client, 'plans/'.$free->id, ['feature_limits' => $limits], 'PATCH')->assertUnprocessable();
        $this->assertSame($before, $free->fresh()->getRawOriginal());
    }

    public function test_grants_snapshot_server_terms_use_calendar_months_and_reject_client_authority(): void
    {
        $this->travelTo(Carbon::parse('2027-01-31 12:00:00', 'UTC'));
        [$client, $codes] = $this->login();
        $user = User::factory()->create();
        $this->reauth($client, $codes[1])->assertOk();
        $data = ['user_id' => $user->id, 'plan_id' => Plan::where('slug', 'premium-monthly')->value('id')];
        foreach (['price', 'currency', 'is_demo', 'status', 'actor_id', 'starts_at', 'terms_snapshot'] as $field) {
            $this->write($client, 'subscriptions', $data + [$field => 'untrusted'])->assertUnprocessable();
        }
        $response = $this->write($client, 'subscriptions', $data)->assertOk()->assertJsonPath('data.ends_at', '2027-02-28T12:00:00+00:00')
            ->assertJsonPath('data.terms_snapshot.price', '4.990')->assertJsonPath('data.is_demo', true);
        $resolver = app(SubscriptionEntitlements::class);
        $this->assertSame(30, $resolver->limit($user, 'ai_progress_analysis'));
        $this->assertTrue($resolver->allows($user, 'advanced_analytics'));
        $this->assertFalse($resolver->allows($user, 'unknown_feature'));
        $this->assertNull($user->creatorProfile);
        $this->assertSame(1, $user->notifications()->count());
        $this->assertSame($response->json('data.id'), $resolver->resolve($user)['subscription_id']);
    }

    public function test_plan_edits_and_deactivation_preserve_existing_snapshot_but_change_future_grants(): void
    {
        [$client, $codes] = $this->login();
        $user = User::factory()->create();
        $subscription = $this->grant($client, $codes, $user);
        $original = $subscription->getRawOriginal();
        $plan = $subscription->plan;
        $limits = $plan->feature_limits;
        $limits['ai_progress_analysis']['limit'] = 999;
        $this->reauth($client, $codes[2])->assertOk();
        $this->write($client, 'plans/'.$plan->id, ['price' => '99.999', 'feature_limits' => $limits], 'PATCH')->assertOk();
        $this->reauth($client, $codes[3])->assertOk();
        $this->write($client, 'plans/'.$plan->id.'/deactivate')->assertOk();
        $this->assertSame($original, $subscription->fresh()->getRawOriginal());
        $this->assertSame(30, app(SubscriptionEntitlements::class)->limit($user, 'ai_progress_analysis'));
        $next = User::factory()->create();
        $this->reauth($client, $codes[4])->assertOk();
        $this->write($client, 'subscriptions', ['user_id' => $next->id, 'plan_id' => $plan->id])->assertConflict();
        $this->write($client, 'subscriptions/'.$subscription->id.'/extend', ['duration_days' => 1])->assertConflict();
        $this->write($client, 'plans/'.$plan->id.'/activate')->assertOk();
        $new = $this->grant($client, $codes, $next, 5);
        $this->assertSame('99.999', $new->terms_snapshot['price']);
        $this->assertSame(999, app(SubscriptionEntitlements::class)->limit($next, 'ai_progress_analysis'));
    }

    public function test_paid_grants_require_verified_eligible_adults_and_demo_switch(): void
    {
        [$client, $codes] = $this->login();
        $this->reauth($client, $codes[1])->assertOk();
        foreach ([['date_of_birth' => today()->subYears(15)], ['email_verified_at' => null], ['account_status' => 'suspended'],
            ['account_status' => 'banned'], ['deactivated_at' => now()], ['deletion_requested_at' => now()]] as $attributes) {
            $user = User::factory()->create($attributes);
            $this->write($client, 'subscriptions', ['user_id' => $user->id, 'plan_id' => Plan::where('slug', 'premium-monthly')->value('id')])->assertConflict();
            $this->assertSame('account_ineligible', app(SubscriptionEntitlements::class)->resolve($user)['resolution']);
            $this->assertSame(0, app(SubscriptionEntitlements::class)->limit($user, 'ai_writing'));
        }
        $user = User::factory()->create();
        SystemSetting::where('key', 'commerce.demo_enabled')->update(['value' => 'false']);
        $this->write($client, 'subscriptions', ['user_id' => $user->id, 'plan_id' => Plan::where('slug', 'premium-monthly')->value('id')])->assertConflict();
        $this->assertSame(0, Subscription::count());
    }

    public function test_time_boundaries_and_unknown_legacy_terms_fail_closed_without_rewriting_rows(): void
    {
        [$client, $codes] = $this->login();
        $user = User::factory()->create();
        $subscription = $this->grant($client, $codes, $user);
        $resolver = app(SubscriptionEntitlements::class);
        $subscription->forceFill(['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)])->save();
        $this->assertSame('free', $resolver->resolve($user)['effective_plan']['slug']);
        $this->travel(1)->days();
        $this->assertSame('premium-monthly', $resolver->resolve($user)['effective_plan']['slug']);
        $this->travel(1)->days();
        $this->assertSame('free', $resolver->resolve($user)['effective_plan']['slug']);
        $this->assertSame('active', $subscription->fresh()->status);
        $subscription->forceFill(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'terms_snapshot' => null, 'terms_captured_at' => null])->save();
        $original = $subscription->fresh()->getRawOriginal();
        $this->assertSame('terms_unavailable', $resolver->resolve($user)['resolution']);
        $this->assertSame($original, $subscription->fresh()->getRawOriginal());
    }

    public function test_conflicting_legacy_periods_and_invalid_snapshots_do_not_grant_premium(): void
    {
        [$client, $codes] = $this->login();
        $user = User::factory()->create();
        $subscription = $this->grant($client, $codes, $user);
        $terms = $subscription->terms_snapshot;
        $bad = $terms;
        $bad['feature_limits']['ai_writing']['limit'] = '100000';
        $subscription->forceFill(['terms_snapshot' => $bad])->save();
        $this->assertSame('terms_unavailable', app(SubscriptionEntitlements::class)->resolve($user)['resolution']);
        $subscription->forceFill(['terms_snapshot' => $terms])->save();
        Subscription::factory()->create(['user_id' => $user->id, 'plan_id' => $subscription->plan_id]);
        $this->assertSame('conflicting_subscriptions', app(SubscriptionEntitlements::class)->resolve($user)['resolution']);
        $this->adminRequest('GET', 'subscriptions/statistics', $client)->assertOk()->assertJsonPath('data.effective.effective_subscriptions', 0);
    }

    public function test_cancellation_is_immediate_preserves_history_and_retries_require_new_proof(): void
    {
        [$client, $codes] = $this->login();
        $user = User::factory()->create();
        $tracker = Tracker::factory()->create(['user_id' => $user->id, 'title' => 'Private progress sentinel']);
        $progress = $tracker->fresh()->getRawOriginal();
        $subscription = $this->grant($client, $codes, $user);
        $terms = $subscription->terms_snapshot;
        $ends = $subscription->getRawOriginal('ends_at');
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'subscription-cancel-001']);
        $this->reauth($client, $codes[2])->assertOk();
        $this->write($client, 'subscriptions/'.$subscription->id.'/cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->write($client, 'subscriptions/'.$subscription->id.'/cancel')->assertForbidden();
        $this->reauth($client, $codes[3])->assertOk();
        $this->write($client, 'subscriptions/'.$subscription->id.'/cancel')->assertOk();
        $this->assertSame($terms, $subscription->fresh()->terms_snapshot);
        $this->assertSame($ends, $subscription->fresh()->getRawOriginal('ends_at'));
        $this->assertSame($progress, $tracker->fresh()->getRawOriginal());
        $this->assertSame('free', app(SubscriptionEntitlements::class)->resolve($user)['effective_plan']['slug']);
        $this->assertSame(1, AuditLog::where('action', 'subscription.cancelled')->count());
        $this->assertSame(2, $user->notifications()->count());
    }

    public function test_extensions_are_bounded_nonoverlapping_idempotent_and_keep_original_terms(): void
    {
        [$client, $codes] = $this->login();
        $user = User::factory()->create();
        $subscription = $this->grant($client, $codes, $user);
        $terms = $subscription->terms_snapshot;
        $ends = $subscription->ends_at->copy()->addDays(7)->toIso8601String();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'subscription-extend-001']);
        $this->reauth($client, $codes[2])->assertOk();
        $this->write($client, 'subscriptions/'.$subscription->id.'/extend', ['duration_days' => 7])->assertOk()->assertJsonPath('data.ends_at', $ends);
        $this->write($client, 'subscriptions/'.$subscription->id.'/extend', ['duration_days' => 7])->assertForbidden();
        $this->reauth($client, $codes[3])->assertOk();
        $this->write($client, 'subscriptions/'.$subscription->id.'/extend', ['duration_days' => 7])->assertOk()->assertJsonPath('data.ends_at', $ends);
        $this->assertSame($terms, $subscription->fresh()->terms_snapshot);
        $this->reauth($client, $codes[4])->assertOk();
        $this->write($client, 'subscriptions/'.$subscription->id.'/extend', ['duration_days' => 91])->assertUnprocessable();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'subscription-extend-002']);
        Subscription::factory()->create(['user_id' => $user->id, 'plan_id' => $subscription->plan_id,
            'starts_at' => $subscription->fresh()->ends_at, 'ends_at' => $subscription->fresh()->ends_at->addMonth()]);
        $this->write($client, 'subscriptions/'.$subscription->id.'/extend', ['duration_days' => 1])->assertConflict();
        $this->assertSame(1, AuditLog::where('action', 'subscription.extended')->count());
    }

    public function test_duplicate_grants_and_conflicting_receipts_do_not_create_another_period_or_notice(): void
    {
        [$client, $codes] = $this->login();
        $user = User::factory()->create();
        $data = ['user_id' => $user->id, 'plan_id' => Plan::where('slug', 'premium-monthly')->value('id')];
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'subscription-grant-001']);
        $this->reauth($client, $codes[1])->assertOk();
        $id = $this->write($client, 'subscriptions', $data)->assertOk()->json('data.id');
        $this->write($client, 'subscriptions', $data)->assertForbidden();
        $this->reauth($client, $codes[2])->assertOk();
        $this->write($client, 'subscriptions', $data)->assertOk()->assertJsonPath('data.id', $id);
        $this->reauth($client, $codes[3])->assertOk();
        $this->write($client, 'subscriptions', $data + ['reason' => 'A different synthetic administrative reason.'])->assertConflict();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'subscription-grant-002']);
        $this->write($client, 'subscriptions', $data)->assertConflict();
        $this->assertSame(1, Subscription::where('user_id', $user->id)->count());
        $this->assertSame(1, AuditLog::where('action', 'subscription.created')->count());
        $this->assertSame(1, $user->notifications()->count());
    }

    public function test_extension_cannot_reactivate_terminal_future_or_unknown_terms_or_exceed_the_horizon(): void
    {
        [$client, $codes] = $this->login();
        $user = User::factory()->create();
        $subscription = $this->grant($client, $codes, $user);
        $this->reauth($client, $codes[2])->assertOk();
        foreach ([['status' => 'cancelled', 'cancelled_at' => now()],
            ['status' => 'expired', 'cancelled_at' => null, 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()],
            ['status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addYearNoOverflow()],
            ['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)],
            ['starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'terms_snapshot' => null, 'terms_captured_at' => null]] as $state) {
            $subscription->forceFill($state)->save();
            $before = $subscription->fresh()->getRawOriginal();
            $this->write($client, 'subscriptions/'.$subscription->id.'/extend', ['duration_days' => 1])->assertConflict();
            $this->assertSame($before, $subscription->fresh()->getRawOriginal());
        }
        $this->write($client, 'subscriptions/'.$subscription->id.'/cancel')->assertOk();
        $this->assertSame(0, AuditLog::where('action', 'subscription.extended')->count());
    }

    public function test_audit_failure_rolls_back_plan_and_subscription_changes_proof_receipts_and_notices(): void
    {
        [$client, $codes] = $this->login();
        $user = User::factory()->create();
        $subscription = $this->grant($client, $codes, $user);
        $before = $subscription->getRawOriginal();
        $next = User::factory()->create();
        $this->reauth($client, $codes[2])->assertOk();
        AuditLog::creating(fn () => throw new \RuntimeException('Synthetic commerce audit failure.'));
        try {
            $this->write($client, 'subscriptions', ['user_id' => $next->id, 'plan_id' => $subscription->plan_id])->assertStatus(500);
            $this->write($client, 'plans/'.$subscription->plan_id, ['price' => '9.999'], 'PATCH')->assertStatus(500);
            $this->write($client, 'subscriptions/'.$subscription->id.'/extend', ['duration_days' => 1])->assertStatus(500);
            $this->write($client, 'subscriptions/'.$subscription->id.'/cancel')->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertSame($before, $subscription->fresh()->getRawOriginal());
        $this->assertSame('4.990', $subscription->plan->fresh()->price);
        $this->assertSame(0, $next->subscriptions()->count());
        $this->assertSame(1, $user->notifications()->count());
        $this->write($client, 'subscriptions/'.$subscription->id.'/cancel')->assertOk();
    }

    public function test_account_and_creator_restrictions_are_independent_of_paid_terms(): void
    {
        [$client, $codes, $actor] = $this->login();
        $user = User::factory()->create();
        $subscription = $this->grant($client, $codes, $user);
        CreatorProfile::forceCreate(['user_id' => $user->id, 'expertise' => 'Synthetic expertise', 'public_author_name' => 'Synthetic author', 'status' => 'revoked', 'approved_at' => now()]);
        $this->assertSame('paid', app(SubscriptionEntitlements::class)->resolve($user)['resolution']);
        ModerationAction::forceCreate(['admin_id' => $actor->id, 'issuer_role' => 'super_admin', 'target_type' => 'user', 'target_id' => $user->id,
            'action_type' => 'ban_account', 'reason' => self::REASON, 'status' => 'active', 'starts_at' => now()]);
        $this->assertSame('account_ineligible', app(SubscriptionEntitlements::class)->resolve($user)['resolution']);
        $this->assertSame('active', $subscription->fresh()->status);
        $this->reauth($client, $codes[2])->assertOk();
        $this->write($client, 'subscriptions/'.$subscription->id.'/extend', ['duration_days' => 1])->assertConflict();
        $this->write($client, 'subscriptions/'.$subscription->id.'/cancel')->assertOk();
    }

    public function test_statistics_distinguish_retained_temporal_and_real_entitlements_without_revenue(): void
    {
        [$client, $codes] = $this->login();
        $first = User::factory()->create();
        $active = $this->grant($client, $codes, $first);
        $second = User::factory()->create();
        Subscription::factory()->create(['user_id' => $second->id, 'plan_id' => $active->plan_id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addMonth()]);
        Subscription::factory()->expired()->create(['user_id' => $first->id, 'plan_id' => $active->plan_id]);
        Subscription::factory()->cancelled()->create(['user_id' => $first->id, 'plan_id' => $active->plan_id]);
        $this->adminRequest('GET', 'subscriptions/statistics', $client)->assertOk()->assertJsonPath('data.total', 4)
            ->assertJsonPath('data.unique_subscribed_users', 2)->assertJsonPath('data.effective.effective_subscriptions', 1)
            ->assertJsonPath('data.by_temporal_status.scheduled', 1)->assertJsonPath('data.by_temporal_status.expired', 1)
            ->assertJsonPath('data.by_temporal_status.cancelled', 1)->assertJsonPath('data.real_recurring_revenue.available', false);
        $this->adminRequest('GET', 'plans/statistics', $client)->assertOk()->assertJsonPath('data.free_fallback_users', 1)
            ->assertJsonPath('data.effective_paid_distribution.by_plan.premium-monthly', 1);
        $this->adminRequest('GET', 'subscriptions?expires_from='.today()->toDateString().'&temporal_status=scheduled', $client)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.effective_entitlement', false);
    }

    public function test_demo_switch_does_not_cancel_existing_access_and_real_operations_fail_closed(): void
    {
        [$client, $codes] = $this->login();
        $user = User::factory()->create();
        $subscription = $this->grant($client, $codes, $user);
        SystemSetting::where('key', 'commerce.demo_enabled')->update(['value' => 'false']);
        $this->assertSame('paid', app(SubscriptionEntitlements::class)->resolve($user)['resolution']);
        $this->reauth($client, $codes[2])->assertOk();
        $this->write($client, 'subscriptions/'.$subscription->id.'/extend', ['duration_days' => 1])->assertConflict();
        if (DB::connection()->getDriverName() === 'mariadb') {
            try {
                $subscription->forceFill(['is_demo' => false])->save();
                $this->fail('Real subscription bypassed the demo CHECK constraint.');
            } catch (QueryException $error) {
                $this->assertStringContainsString('subscriptions_demo_check', $error->getMessage());
            }
        } else {
            $subscription->forceFill(['is_demo' => false])->save();
            $this->write($client, 'subscriptions/'.$subscription->id.'/cancel')->assertConflict();
            $this->assertSame('terms_unavailable', app(SubscriptionEntitlements::class)->resolve($user)['resolution']);
        }
    }

    public function test_free_configuration_failure_denies_resolution_and_admins_are_not_regular_subscribers(): void
    {
        [$client, , $actor] = $this->login();
        $user = User::factory()->create();
        $this->assertSame('free', app(SubscriptionEntitlements::class)->resolve($user)['effective_plan']['slug']);
        Plan::free()->update(['is_active' => false]);
        $this->adminRequest('GET', 'users/'.$user->id.'/subscription', $client)->assertStatus(503);
        $this->expectException(\TypeError::class);
        app(SubscriptionEntitlements::class)->resolve($actor);
    }

    public function test_authentication_fixed_permissions_pending_totp_and_real_csrf_are_enforced(): void
    {
        $this->adminRequest('GET', 'plans')->assertUnauthorized();
        [$ordinary, , $ordinaryCodes] = $this->createAdminWithTotp();
        $ordinaryClient = $this->authenticate($ordinary, $ordinaryCodes[0]);
        $user = User::factory()->create();
        $this->adminRequest('GET', 'plans', $ordinaryClient)->assertForbidden();
        $this->adminRequest('GET', 'users/'.$user->id.'/subscription', $ordinaryClient)->assertForbidden();
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $pending = $this->beginLogin($actor);
        $this->adminRequest('GET', 'subscriptions', $pending)->assertUnauthorized();
        $this->verifyCode($pending, $codes[0])->assertOk();
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->adminRequest('POST', 'subscriptions')->assertStatus(419);
    }
}
