<?php

namespace App\Services\Admin\Dashboard;

use App\Models\Admin\SystemSetting;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;

class DashboardAnalytics
{
    public const MODULE_PERMISSIONS = [
        'overview' => [],
        'user-growth' => ['dashboard.analytics.view'],
        'progress-activity' => ['dashboard.analytics.view'],
        'trackers' => ['dashboard.analytics.view'],
        'engagement' => ['dashboard.analytics.view'],
        'moderation' => ['reports.view'],
        'creators' => ['dashboard.analytics.view', 'creators.view'],
        'marketplace' => ['dashboard.analytics.view', 'marketplace.products.view', 'marketplace.purchases.view'],
        'subscriptions' => ['dashboard.analytics.view', 'plans.view', 'subscriptions.view'],
        'ai-usage' => ['dashboard.analytics.view', 'ai.analytics.view', 'ai.usage.view'],
        'recent-activity' => [],
        'attention-required' => [],
    ];

    public function __construct(
        private OperationalAnalytics $operational,
        private ProgressAnalytics $progress,
        private RestrictedAnalytics $restricted,
        private DashboardActivity $activity,
    ) {}

    public function report(string $module, array $filters, array $grants): array
    {
        $timezone = SystemSetting::query()->where('key', 'dashboard.timezone')->first()?->value;
        if (! is_string($timezone) || ! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            $timezone = 'Asia/Amman';
        }

        $period = AnalyticsPeriod::resolve($filters, CarbonImmutable::now($timezone)->startOfSecond());
        $metadata = $period->metadata();
        // The moving cutoff belongs to the cached response, while equivalent requests share the local interval key.
        unset($metadata['end_exclusive_utc'], $metadata['previous_end_exclusive_utc']);
        $limit = $module === 'recent-activity' ? (int) ($filters['limit'] ?? 10) : 0;
        $key = 'admin-dashboard:v1:'.$module.':'.hash('sha256', json_encode([
            $metadata, $period->now->toDateString(), $limit, $grants,
        ], JSON_THROW_ON_ERROR));
        $seconds = match ($module) {
            'overview' => 60,
            'recent-activity' => 15,
            'attention-required' => 30,
            default => 120,
        };

        return Cache::remember($key, $seconds, function () use ($module, $period, $grants, $limit) {
            $data = match ($module) {
                'overview' => $this->overview($period, $grants),
                'user-growth' => $this->operational->users($period, details: true),
                'progress-activity' => $this->progress->activity($period),
                'trackers' => $this->progress->trackers($period),
                'engagement' => $this->operational->engagement($period, details: true),
                'moderation' => $this->operational->moderation($period, $grants, details: true),
                'creators' => $this->restricted->creators($period, details: true),
                'marketplace' => $this->restricted->marketplace($period, details: true),
                'subscriptions' => $this->restricted->subscriptions($period, details: true),
                'ai-usage' => $this->restricted->ai($period, details: true),
                'recent-activity' => $this->activity->recent($period, $grants, $limit),
                'attention-required' => $this->activity->attention($period, $grants),
            };

            return $data + [
                'period' => $period->metadata(),
                'is_partial_period' => $period->end->lt($period->calendarEnd),
                'generated_at' => $period->now->utc()->toIso8601String(),
            ];
        });
    }

    private function overview(AnalyticsPeriod $period, array $grants): array
    {
        $result = [
            'users' => $this->operational->users($period),
            'progress' => $this->progress->overview($period),
            'engagement' => $this->operational->engagement($period),
            'restricted_sections' => [],
        ];
        $sections = [
            'moderation' => fn () => $this->operational->moderation($period, $grants),
            'creators' => fn () => $this->restricted->creators($period),
            'marketplace' => fn () => $this->restricted->marketplace($period),
            'subscriptions' => fn () => $this->restricted->subscriptions($period),
            'ai-usage' => fn () => $this->restricted->ai($period),
        ];
        foreach ($sections as $section => $metrics) {
            $key = str_replace('-', '_', $section);
            if (array_diff(self::MODULE_PERMISSIONS[$section], $grants) === []) {
                $result[$key] = $metrics();
            } else {
                $result['restricted_sections'][] = $key;
            }
        }

        return $result;
    }
}
