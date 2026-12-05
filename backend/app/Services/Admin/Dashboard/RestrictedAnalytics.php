<?php

namespace App\Services\Admin\Dashboard;

use App\Models\Commerce\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class RestrictedAnalytics
{
    public function creators(AnalyticsPeriod $period, bool $details = false): array
    {
        $profiles = DB::table('creator_profiles');
        $applications = DB::table('creator_applications');
        if (! $details) {
            return [
                'active_creators' => $profiles->where('status', 'active')->count(),
                'pending_applications' => $applications->where('status', 'pending')->count(),
            ];
        }

        $reviewed = AnalyticsQuery::inPeriod($applications, 'reviewed_at', $period)->whereIn('status', ['approved', 'rejected']);
        $statuses = AnalyticsQuery::counts($applications, [
            'pending_applications' => "status = 'pending'", 'approved_applications' => "status = 'approved'",
            'rejected_applications' => "status = 'rejected'", 'withdrawn_applications' => "status = 'withdrawn'",
        ]);
        $profileCounts = AnalyticsQuery::counts($profiles, [
            'active_creators' => "status = 'active'", 'suspended_creators' => "status = 'suspended'", 'revoked_creators' => "status = 'revoked'",
        ]);

        return [
            'summary' => $profileCounts + [
                'new_approved_creators' => AnalyticsQuery::inPeriod($profiles, 'approved_at', $period)->count(),
                'books_created' => AnalyticsQuery::inPeriod(DB::table('books'), 'created_at', $period)->count(),
                'products_created' => AnalyticsQuery::inPeriod(DB::table('products'), 'created_at', $period)->count(),
                'published_creator_products' => $this->publishedProducts()->count(),
                'approval_rate' => AnalyticsQuery::rate((clone $reviewed)->where('status', 'approved')->count(), $reviewed->count()),
            ],
            'applications' => $statuses,
            'application_status_distribution' => AnalyticsQuery::distribution($applications, 'status', 'status'),
            'application_comparison' => AnalyticsQuery::compare($applications, 'created_at', $period),
            'application_series' => AnalyticsQuery::series($applications, 'created_at', $period),
        ];
    }

    public function marketplace(AnalyticsPeriod $period, bool $details = false): array
    {
        $products = DB::table('products');
        $versions = DB::table('product_versions');
        $demo = DB::table('purchases')->where('is_demo', true);
        $published = $this->publishedProducts();
        $completed = (clone $demo)->where('purchases.status', 'completed')->whereNull('purchases.revoked_at');
        $result = ['published_products' => $published->count(), 'completed_demo_purchases' => $completed->count()];
        if (! $details) {
            return $result;
        }

        $purchasesInPeriod = AnalyticsQuery::inPeriod($completed, 'purchased_at', $period);
        $top = (clone $completed)->join('product_versions', 'product_versions.id', '=', 'purchases.product_version_id')
            ->joinSub($published->select('products.id'), 'listed', 'listed.id', '=', 'product_versions.product_id')
            ->select('product_versions.product_id')->selectRaw('COUNT(*) AS count')->groupBy('product_versions.product_id')
            ->orderByDesc('count')->orderBy('product_versions.product_id')->limit(5)->get()
            ->map(fn ($row) => ['product_id' => (int) $row->product_id, 'count' => (int) $row->count])->all();

        return [
            'products' => $result + AnalyticsQuery::counts($products, [
                'unpublished_products' => "status IN ('draft', 'unpublished')", 'suspended_products' => "status = 'suspended'",
            ]) + ['awaiting_review' => (clone $versions)->where('status', 'pending_review')->distinct()->count('product_id')],
            'versions' => AnalyticsQuery::counts($versions, [
                'approved' => "status = 'approved'", 'rejected' => "status = 'rejected'",
            ]),
            'product_type_distribution' => AnalyticsQuery::distribution($products, 'type', 'type'),
            'demo_commerce' => [
                'is_simulated' => true, 'completed_purchases' => $result['completed_demo_purchases'],
                'revoked_purchases' => (clone $demo)->where('status', 'revoked')->count(),
                'completed_in_period' => $purchasesInPeriod->count(),
                'gross_demo_purchase_value' => (object) AnalyticsQuery::money($purchasesInPeriod, 'price_at_purchase', 'currency', 3),
                'purchase_series' => AnalyticsQuery::series($completed, 'purchased_at', $period),
                'purchase_comparison' => AnalyticsQuery::compare($completed, 'purchased_at', $period),
                'top_selling_products' => $top,
            ],
            'real_revenue' => ['available' => false, 'reason' => 'REAL_PAYMENTS_NOT_IMPLEMENTED'],
        ];
    }

    private function publishedProducts(): Builder
    {
        return DB::table('products')->join('creator_profiles', 'creator_profiles.id', '=', 'products.creator_profile_id')
            ->where('products.status', 'published')->where('creator_profiles.status', 'active')
            ->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('product_versions')
                ->whereColumn('product_versions.product_id', 'products.id')->where('product_versions.status', 'approved'));
    }

    public function subscriptions(AnalyticsPeriod $period, bool $details = false): array
    {
        $utc = $period->now->utc();
        $effective = Subscription::query()->effectiveAt($utc)->toBase();
        $premium = $this->eligiblePremium($period->now);
        $result = [
            'effective_premium_subscriptions' => $premium->count(),
            'effective_premium_subscribers' => (clone $premium)->distinct()->count('subscriptions.user_id'),
        ];
        if (! $details) {
            return $result;
        }

        $subscriptions = DB::table('subscriptions');
        $cancelled = (clone $subscriptions)->where(fn (Builder $q) => $q->where('status', 'cancelled')->orWhere('cancelled_at', '<=', $utc));
        $expired = (clone $subscriptions)->where('status', '<>', 'cancelled')
            ->where(fn (Builder $q) => $q->whereNull('cancelled_at')->orWhere('cancelled_at', '>', $utc))
            ->where(fn (Builder $q) => $q->where('status', 'expired')->orWhere('ends_at', '<=', $utc));
        $plans = (clone $effective)->join('plans', 'plans.id', '=', 'subscriptions.plan_id');
        $activeUsers = DB::table('users')->where('account_status', 'active')->count();

        return [
            'summary' => $result + [
                'effective_subscription_records' => $effective->count(),
                'unique_effective_subscribers' => (clone $effective)->distinct()->count('user_id'),
                'free_entitlement_users' => $activeUsers - $result['effective_premium_subscribers'],
                'expired_subscriptions' => $expired->count(), 'cancelled_subscriptions' => $cancelled->count(),
                'new_subscriptions' => AnalyticsQuery::inPeriod($subscriptions, 'created_at', $period)->count(),
                'demo_subscription_records' => (clone $subscriptions)->where('is_demo', true)->count(),
                'effective_demo_records' => (clone $effective)->where('is_demo', true)->count(),
            ],
            'activation_series' => AnalyticsQuery::series($subscriptions, 'starts_at', $period),
            'activation_comparison' => AnalyticsQuery::compare($subscriptions, 'starts_at', $period),
            'effective_plan_distribution' => AnalyticsQuery::distribution($plans, 'plans.slug', 'plan'),
            'real_recurring_revenue' => ['available' => false, 'reason' => 'REAL_PAYMENTS_NOT_IMPLEMENTED'],
        ];
    }

    public function eligiblePremium(CarbonImmutable $time): Builder
    {
        return Subscription::query()->effectiveAt($time->utc())->toBase()
            ->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->join('users', 'users.id', '=', 'subscriptions.user_id')
            ->whereIn('plans.slug', ['premium-monthly', 'premium-yearly'])
            ->where('users.account_status', 'active')->whereNotNull('users.email_verified_at')
            ->where('users.date_of_birth', '<=', $time->subYearsNoOverflow(18)->toDateString());
    }

    public function ai(AnalyticsPeriod $period, bool $details = false): array
    {
        $logs = DB::table('ai_usage_logs');
        $selected = AnalyticsQuery::inPeriod($logs, 'created_at', $period);
        if (! $details) {
            return ['requests_in_period' => $selected->count(), 'failed_requests_in_period' => $selected->where('status', 'failed')->count()];
        }

        $data = AnalyticsQuery::counts($selected, [
            'completed' => "status = 'completed'", 'failed' => "status = 'failed'", 'pending' => "status = 'pending'",
            'processing' => "status = 'processing'", 'requests_with_estimated_cost' => 'estimated_cost IS NOT NULL AND cost_currency IS NOT NULL',
        ]);
        $usage = (clone $selected)->selectRaw(
            'SUM(input_tokens) AS input_tokens, SUM(output_tokens) AS output_tokens, AVG(duration_ms) AS duration_ms'
        )->first();
        $synthetic = (clone $selected)->where('provider', 'synthetic');
        $other = (clone $selected)->where('provider', '<>', 'synthetic');

        return [
            'summary' => ['total_recorded_requests' => $logs->count(), 'requests_in_period' => $data['total']] + $data + [
                'recorded_input_tokens' => $usage->input_tokens === null ? null : (int) $usage->input_tokens,
                'recorded_output_tokens' => $usage->output_tokens === null ? null : (int) $usage->output_tokens,
                'average_recorded_duration_ms' => $usage->duration_ms === null ? null : round((float) $usage->duration_ms, 2),
                'unknown_cost_requests' => $data['total'] - $data['requests_with_estimated_cost'],
            ],
            'feature_distribution' => AnalyticsQuery::distribution($selected, 'feature_type', 'feature'),
            'provider_distribution' => AnalyticsQuery::distribution($selected, 'provider', 'provider'),
            'model_distribution' => AnalyticsQuery::distribution($selected, 'model', 'model'),
            'estimated_costs' => [
                'synthetic_requests' => $synthetic->count(), 'non_synthetic_requests' => $other->count(),
                'synthetic_by_currency' => (object) AnalyticsQuery::money($synthetic, 'estimated_cost', 'cost_currency', 6),
                'non_synthetic_by_currency' => (object) AnalyticsQuery::money($other, 'estimated_cost', 'cost_currency', 6),
                'verified_invoices_available' => false,
            ],
            'request_series' => AnalyticsQuery::series($logs, 'created_at', $period, [
                'count' => 'COUNT(*)', 'failed' => "COUNT(CASE WHEN status = 'failed' THEN 1 END)",
            ]),
            'request_comparison' => AnalyticsQuery::compare($logs, 'created_at', $period),
        ];
    }
}
