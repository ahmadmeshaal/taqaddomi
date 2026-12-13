<?php

namespace App\Services\Admin\Dashboard;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DashboardActivity
{
    public function recent(AnalyticsPeriod $period, array $grants, int $limit): array
    {
        $sources = [
            ['user_registered', 'users.view', 'users', 'created_at'],
            ['tracker_created', 'trackers.view_moderation', 'trackers', 'created_at', ['visibility' => 'shared']],
            ['report_submitted', 'reports.view', 'reports', 'created_at'],
            ['report_resolved', 'reports.view', 'reports', 'resolved_at', ['status' => 'resolved']],
            ['user_moderation_action_created', 'moderation.actions.view', 'moderation_actions', 'created_at', ['target_type' => 'user']],
            ['user_moderation_action_revoked', 'moderation.actions.view', 'moderation_actions', 'revoked_at', ['target_type' => 'user']],
            ['creator_application_submitted', 'creators.view', 'creator_applications', 'created_at'],
            ['creator_application_reviewed', 'creators.view', 'creator_applications', 'reviewed_at'],
            ['product_submitted_for_review', 'marketplace.products.view', 'product_versions', 'submitted_at'],
            ['demo_purchase_completed', 'marketplace.purchases.view', 'purchases', 'purchased_at', ['status' => 'completed', 'is_demo' => true]],
            ['demo_subscription_activated', 'subscriptions.view', 'subscriptions', 'starts_at', ['is_demo' => true]],
        ];
        $union = null;
        foreach ($sources as $source) {
            [$type, $permission, $table, $time, $conditions] = $source + [4 => []];
            if (! in_array($permission, $grants, true)) {
                continue;
            }
            $query = AnalyticsQuery::inPeriod(DB::table($table)->where($conditions), $time, $period)
                ->selectRaw('? AS type', [$type])->addSelect('id AS reference_id', $time.' AS occurred_at');
            $union = $union === null ? $query : $union->unionAll($query);
        }
        if ($union === null) {
            return ['items' => []];
        }

        return ['items' => DB::query()->fromSub($union, 'events')->orderByDesc('occurred_at')->orderBy('type')
            ->orderByDesc('reference_id')->limit($limit)->get()->map(fn ($row) => [
                'type' => $row->type, 'reference_id' => (int) $row->reference_id,
                'occurred_at' => CarbonImmutable::parse($row->occurred_at, 'UTC')->toIso8601String(),
            ])->all()];
    }

    public function attention(AnalyticsPeriod $period, array $grants): array
    {
        $items = [];
        $indicators = [
            ['urgent_reports', 'reports.view', 'urgent', 'moderation', fn () => DB::table('reports')
                ->where('priority', 'urgent')->whereIn('status', ['pending', 'under_review'])->count()],
            ['pending_reports', 'reports.view', 'normal', 'moderation', fn () => DB::table('reports')->where('status', 'pending')->count()],
            ['unassigned_reports', 'reports.view', 'normal', 'moderation', fn () => DB::table('reports')
                ->whereNull('assigned_to_admin_id')->whereIn('status', ['pending', 'under_review'])->count()],
            ['escalated_reports', 'reports.view', 'urgent', 'moderation', fn () => DB::table('reports')
                ->whereNotNull('escalated_at')->whereIn('status', ['pending', 'under_review'])->count()],
            ['pending_appeals', 'appeals.view', 'normal', 'moderation', fn () => DB::table('account_appeals')->where('status', 'pending')->count()],
            ['pending_creator_applications', 'creators.view', 'normal', 'creators', fn () => DB::table('creator_applications')->where('status', 'pending')->count()],
            ['pending_product_reviews', 'marketplace.products.review', 'normal', 'marketplace', fn () => DB::table('product_versions')
                ->where('status', 'pending_review')->count()],
            ['failed_ai_requests', 'ai.usage.view', 'normal', 'ai', fn () => AnalyticsQuery::inPeriod(
                DB::table('ai_usage_logs')->where('status', 'failed'), 'created_at', $period,
            )->count()],
        ];
        foreach ($indicators as [$key, $permission, $priority, $module, $count]) {
            if (in_array($permission, $grants, true)) {
                $items[] = ['key' => $key, 'count' => $count(), 'priority' => $priority, 'module' => $module];
            }
        }

        return ['items' => $items];
    }
}
