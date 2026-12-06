<?php

namespace App\Services\Commerce;

use App\Models\Commerce\Plan;
use App\Models\Commerce\Subscription;
use Brick\Math\BigDecimal;

class PlanConfiguration
{
    public const PERIODS = ['free' => 'none', 'premium-monthly' => 'monthly', 'premium-yearly' => 'yearly'];

    public const FLAGS = ['advanced_analytics', 'progress_pdf_reports', 'advanced_customization'];

    public const QUOTAS = ['ai_progress_analysis', 'ai_writing', 'ai_recaps'];

    public function validLimits(mixed $limits): bool
    {
        if (! is_array($limits) || count($limits) !== 6 || array_diff(array_keys($limits), [...self::FLAGS, ...self::QUOTAS])) {
            return false;
        }
        foreach (self::FLAGS as $key) {
            if (! is_bool($limits[$key] ?? null)) {
                return false;
            }
        }
        foreach (self::QUOTAS as $key) {
            $quota = $limits[$key] ?? null;
            if (! is_array($quota) || count($quota) !== 2 || ! is_int($quota['limit'] ?? null)
                || $quota['limit'] < 0 || $quota['limit'] > 100000 || ($quota['period'] ?? null) !== 'month') {
                return false;
            }
        }

        return true;
    }

    public function validTerms(array $terms): bool
    {
        $slug = $terms['slug'] ?? null;

        return is_string($slug) && isset(self::PERIODS[$slug]) && ($terms['billing_period'] ?? null) === self::PERIODS[$slug]
            && is_string($terms['name'] ?? null) && trim($terms['name']) !== '' && mb_strlen($terms['name']) <= 80
            && is_string($terms['price'] ?? null) && preg_match('/^\d{1,9}\.\d{3}$/D', $terms['price'])
            && ($slug !== 'free' || BigDecimal::of($terms['price'])->isZero()) && ($terms['currency'] ?? null) === 'JOD'
            && $this->validLimits($terms['feature_limits'] ?? null);
    }

    public function snapshot(Plan $plan): array
    {
        return ['schema' => 1, 'plan_id' => $plan->id] + $plan->only(['name', 'slug', 'price', 'currency', 'billing_period', 'feature_limits']);
    }

    public function validSnapshot(Subscription $subscription): bool
    {
        $terms = $subscription->terms_snapshot;

        return is_array($terms) && count($terms) === 8 && ($terms['schema'] ?? null) === 1
            && ($terms['plan_id'] ?? null) === (int) $subscription->plan_id && $this->validTerms($terms)
            && $terms['slug'] !== 'free' && $terms['slug'] === $subscription->plan?->slug
            && $subscription->terms_captured_at !== null && $subscription->terms_captured_at->lte(now())
            && $subscription->ends_at !== null && $subscription->starts_at->lt($subscription->ends_at);
    }

    public function deniedLimits(): array
    {
        return array_fill_keys(self::FLAGS, false) + array_fill_keys(self::QUOTAS, ['limit' => 0, 'period' => 'month']);
    }
}
