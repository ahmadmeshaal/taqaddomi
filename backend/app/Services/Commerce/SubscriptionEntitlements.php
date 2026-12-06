<?php

namespace App\Services\Commerce;

use App\Models\Account\User;
use App\Models\Commerce\Plan;
use App\Models\Commerce\Subscription;
use App\Services\Creator\CreatorEligibility;
use Illuminate\Support\Facades\DB;

class SubscriptionEntitlements
{
    /** Account criteria only; a Creator profile is neither needed nor sufficient. */
    public function eligibleUsers()
    {
        return app(CreatorEligibility::class)->eligibleUsers();
    }

    public function accountEligible(User $user): bool
    {
        return app(CreatorEligibility::class)->accountEligible($user);
    }

    public function fallback(): ?Plan
    {
        $free = Plan::free()->first();

        return $free && $free->is_active && app(PlanConfiguration::class)->validTerms($free->attributesToArray()) ? $free : null;
    }

    public function temporalPaid()
    {
        return Subscription::query()->effectiveAt(now())->whereHas('plan', fn ($q) => $q->where('slug', '<>', 'free'));
    }

    /** SQL prefilter. Canonical snapshot validation remains mandatory before granting access. */
    public function candidates()
    {
        return $this->temporalPaid()->where('is_demo', true)->whereNotNull('terms_snapshot')->where('terms_captured_at', '<=', now())
            ->whereHas('plan', fn ($q) => $q->whereIn('slug', ['premium-monthly', 'premium-yearly']))
            ->whereIn('user_id', $this->eligibleUsers()->select('id'))
            ->whereNotIn('user_id', $this->temporalPaid()->select('user_id')->groupBy('user_id')->havingRaw('COUNT(*) > 1'));
    }

    public function distribution($scope = null): array
    {
        $query = $this->candidates();
        if ($scope !== null) {
            $query->whereIn('id', (clone $scope)->select('subscriptions.id'));
        }
        $result = ['effective_subscriptions' => 0, 'unique_effective_users' => 0, 'by_plan' => []];
        if (! $this->fallback()) {
            return $result;
        }
        $query->with('plan:id,slug')->chunkById(200, function ($rows) use (&$result) {
            foreach ($rows as $row) {
                if (app(PlanConfiguration::class)->validSnapshot($row)) {
                    $result['effective_subscriptions']++;
                    $result['unique_effective_users']++;
                    $slug = $row->terms_snapshot['slug'];
                    $result['by_plan'][$slug] = ($result['by_plan'][$slug] ?? 0) + 1;
                }
            }
        });

        return $result;
    }

    public function resolve(User $user): array
    {
        return DB::transaction(function () use ($user) {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            $configuration = app(PlanConfiguration::class);
            $free = $this->fallback();
            abort_unless($free, 503, 'The Free fallback requires valid configuration.');
            $eligible = $this->accountEligible($current);
            $rows = $this->temporalPaid()->where('user_id', $current->id)->with('plan:id,slug')->limit(2)->get();
            $subscription = $eligible && $rows->count() === 1 && $rows[0]->is_demo && $configuration->validSnapshot($rows[0]) ? $rows[0] : null;
            $terms = $subscription ? $subscription->terms_snapshot : $configuration->snapshot($free);
            $limits = $eligible ? $terms['feature_limits'] : $configuration->deniedLimits();

            return ['user_id' => $current->id, 'effective_plan' => ['id' => $terms['plan_id'], 'slug' => $terms['slug'], 'name' => $terms['name']],
                'subscription_id' => $subscription?->id, 'source' => $subscription ? 'subscription' : 'free_fallback',
                'resolution' => ! $eligible ? 'account_ineligible' : ($subscription ? 'paid' : ($rows->count() > 1 ? 'conflicting_subscriptions' : ($rows->isEmpty() ? 'no_current_subscription' : 'terms_unavailable'))),
                'configured_limits' => $terms['feature_limits'], 'feature_limits' => $limits, 'features_enabled' => $eligible];
        }, 3);
    }

    public function limit(User $user, string $feature): int|bool
    {
        $value = $this->resolve($user)['feature_limits'][$feature] ?? false;

        return is_array($value) ? $value['limit'] : $value;
    }

    public function allows(User $user, string $feature): bool
    {
        return (bool) $this->limit($user, $feature);
    }
}
