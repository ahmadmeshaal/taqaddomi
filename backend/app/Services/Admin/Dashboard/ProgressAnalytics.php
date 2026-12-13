<?php

namespace App\Services\Admin\Dashboard;

use App\Models\Tracking\HabitRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ProgressAnalytics
{
    public function overview(AnalyticsPeriod $period): array
    {
        return $this->trackerCounts() + [
            'total_entries' => DB::table('entries')->whereNull('entries.deleted_at')->count(),
            'entries_in_period' => AnalyticsQuery::inPeriod(DB::table('entries')->whereNull('entries.deleted_at'), 'created_at', $period)->count(),
            'wapm' => $this->wapm($period),
        ];
    }

    public function activity(AnalyticsPeriod $period): array
    {
        $entries = $this->entries();
        $metrics = [
            'journey_entries' => "COUNT(CASE WHEN trackers.type = 'journey' THEN 1 END)",
            'habit_entries' => "COUNT(CASE WHEN trackers.type = 'habit' THEN 1 END)",
            'total_entries' => 'COUNT(*)',
        ];
        $selected = AnalyticsQuery::inPeriod($entries, 'entries.created_at', $period)
            ->selectRaw('COUNT(DISTINCT trackers.user_id) AS makers');
        foreach ($metrics as $alias => $expression) {
            $selected->selectRaw($expression.' AS '.$alias);
        }
        $summary = array_map('intval', (array) $selected->first());
        $wapm = $this->wapm($period);

        return [
            'summary' => [
                'weekly_active_progress_makers' => $wapm['current_week'],
                'unique_progress_makers_in_period' => $summary['makers'],
                'entries_in_period' => $summary['total_entries'],
                'journey_entries' => $summary['journey_entries'], 'habit_entries' => $summary['habit_entries'],
                'average_entries_per_progress_maker' => $summary['makers'] === 0 ? null : round($summary['total_entries'] / $summary['makers'], 2),
            ],
            'wapm' => $wapm,
            'entries_comparison' => AnalyticsQuery::compare(DB::table('entries')->whereNull('entries.deleted_at'), 'created_at', $period),
            'entries_series' => AnalyticsQuery::series($entries, 'entries.created_at', $period, $metrics),
            'wapm_series' => AnalyticsQuery::series($entries, 'entries.created_at', $period,
                ['progress_makers' => 'COUNT(DISTINCT trackers.user_id)'], 'week'),
            'new_trackers_series' => AnalyticsQuery::series(DB::table('trackers'), 'created_at', $period),
        ];
    }

    public function trackers(AnalyticsPeriod $period): array
    {
        $trackerCounts = $this->trackerCounts();
        $categories = DB::table('trackers')->leftJoin('categories', 'categories.id', '=', 'trackers.category_id')
            ->select('categories.id AS category_id', 'categories.name_en', 'categories.name_ar')
            ->selectRaw('COUNT(*) AS count')
            ->groupBy('categories.id', 'categories.name_en', 'categories.name_ar')
            ->orderByDesc('count')->orderBy('categories.id')->get()
            ->map(fn (object $row) => ['category_id' => $row->category_id === null ? null : (int) $row->category_id,
                'name_en' => $row->name_en, 'name_ar' => $row->name_ar, 'count' => (int) $row->count]);
        $rules = HabitRuleVersion::query()->effectiveOn($period->now->toDateString())
            ->join('trackers', 'trackers.id', '=', 'habit_rule_versions.tracker_id')
            ->where('trackers.type', 'habit')->where('trackers.status', 'active')->whereNull('trackers.archived_at')
            ->toBase();

        return [
            'summary' => $trackerCounts + [
                'created_in_period' => AnalyticsQuery::inPeriod(DB::table('trackers'), 'created_at', $period)->count(),
                'completion_events_in_period' => AnalyticsQuery::inPeriod(DB::table('tracker_status_events')
                    ->where('new_status', 'completed'), 'occurred_at', $period)->count(),
            ],
            'creation_series' => AnalyticsQuery::series(DB::table('trackers'), 'created_at', $period),
            'creation_comparison' => AnalyticsQuery::compare(DB::table('trackers'), 'created_at', $period),
            'category_distribution' => $categories->all(),
            'top_categories' => $categories->whereNotNull('category_id')->take(5)->values()->all(),
            'habits' => [
                'total' => $trackerCounts['habit_trackers'], 'active' => $trackerCounts['active_habit_trackers'],
                'current_rule_types' => AnalyticsQuery::distribution($rules, 'habit_rule_versions.rule_type', 'rule_type'),
                'entries_in_period' => AnalyticsQuery::inPeriod($this->entries()->where('trackers.type', 'habit'), 'entries.created_at', $period)->count(),
                'completion_rate' => ['available' => false, 'reason' => 'HISTORICAL_HABIT_COMPLIANCE_ENGINE_REQUIRED'],
            ],
        ];
    }

    public function trackerCounts(?int $userId = null): array
    {
        $query = DB::table('trackers')->when($userId !== null, fn (Builder $q) => $q->where('user_id', $userId));
        $counts = AnalyticsQuery::counts($query, [
            'active_trackers' => "archived_at IS NULL AND status = 'active'",
            'completed_trackers' => "archived_at IS NULL AND status = 'completed'",
            'archived_trackers' => 'archived_at IS NOT NULL',
            'journey_trackers' => "type = 'journey'",
            'habit_trackers' => "type = 'habit'",
            'active_habit_trackers' => "type = 'habit' AND archived_at IS NULL AND status = 'active'",
        ]);
        $counts['total_trackers'] = $counts['total'];
        unset($counts['total']);

        return $counts;
    }

    private function entries(): Builder
    {
        return DB::table('entries')->whereNull('entries.deleted_at')->join('trackers', 'trackers.id', '=', 'entries.tracker_id');
    }

    private function wapm(AnalyticsPeriod $period): array
    {
        $week = $period->now->startOfWeek(CarbonImmutable::SUNDAY);
        $previous = $week->subWeek();
        $previousEnd = $period->now->subWeek()->min($week);
        $count = fn (CarbonImmutable $start, CarbonImmutable $end) => AnalyticsQuery::between(
            $this->entries(), 'entries.created_at', $start, $end,
        )->distinct()->count('trackers.user_id');
        $comparison = AnalyticsPeriod::comparison($count($week, $period->now), $count($previous, $previousEnd));

        return [
            'current_week' => $comparison['current'], 'previous_week' => $comparison['previous'],
            'absolute_change' => $comparison['absolute_change'], 'percentage_change' => $comparison['percentage_change'],
            'week_start' => $week->toDateString(), 'week_end' => $week->addDays(6)->toDateString(),
            'is_partial_week' => true,
        ];
    }
}
