<?php

namespace App\Services\Tracking;

use App\Models\Account\User;
use App\Models\Tracking\Entry;
use App\Models\Tracking\HabitRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PersonalAnalytics
{
    public function __construct(
        private DashboardActivity $dashboard,
        private JourneyEntryAccess $access,
        private HabitProgress $habits,
        private HabitStreaks $streaks,
        private HabitInterruptions $interruptions,
    ) {}

    public function report(User $owner, array $filters): array
    {
        $timezone = $owner->settings()->value('timezone') ?? 'Asia/Amman';
        $now = CarbonImmutable::now($timezone);
        [$from, $until] = $this->window($filters, $now);
        $length = (int) $from->diffInDays($until);
        $previous = $from->subDays($length);
        $interval = $filters['interval'] ?? 'day';
        $trackers = $owner->trackers()->whereIn('type', ['journey', 'habit'])
            ->whereNotIn('id', $this->access->restrictedTargets('tracker'))
            ->when(isset($filters['type']), fn ($query) => $query->where('type', $filters['type']))
            ->when(isset($filters['tracker_id']), fn ($query) => $query->where('id', $filters['tracker_id']))
            ->with('category:id,name_en,name_ar')->orderBy('id')
            ->get(['id', 'user_id', 'title', 'type', 'timezone', 'start_date', 'category_id', 'status', 'archived_at', 'completed_at']);
        abort_if(isset($filters['tracker_id']) && $trackers->isEmpty(), 404);

        $currentTotals = $this->emptyTotals();
        $previousTotals = $this->emptyTotals();
        $byTracker = $trackers->mapWithKeys(fn ($tracker) => [$tracker->id => [
            'id' => $tracker->id, 'title' => $tracker->title, 'type' => $tracker->type,
            'category' => $tracker->category?->only(['id', 'name_en', 'name_ar']),
            'statistics' => $this->emptyTotals(),
        ]])->all();
        $daily = [];
        for ($date = $previous; $date->lt($until); $date = $date->addDay()) {
            $daily[$date->toDateString()] = ['entry_count' => 0, 'duration_minutes' => 0, 'eligible_attempts' => 0];
        }

        $entries = $this->dashboard->authorizedEntries($owner, $now->utc())
            ->whereIn('entries.tracker_id', $trackers->pluck('id'))
            ->where('entries.created_at', '>=', $previous->utc())->where('entries.created_at', '<', $until->utc());
        // Named timezone tables are not installed on every MariaDB deployment. Bind real UTC
        // midnight boundaries instead of assuming a fixed offset or grouping by UTC DATE().
        $cases = [];
        $bindings = [];
        for ($date = $previous; $date->lt($until); $date = $date->addDay()) {
            $cases[] = 'WHEN entries.created_at < ? THEN ?';
            $bindings[] = $date->addDay()->utc()->format('Y-m-d H:i:s');
            $bindings[] = $date->toDateString();
        }
        $daySets = ['current' => [], 'previous' => []];
        $trackerDays = [];
        $categoryDays = [];
        foreach ((clone $entries)->select('entries.tracker_id')
            ->selectRaw('CASE '.implode(' ', $cases).' END AS logged_date', $bindings)
            ->selectRaw('COUNT(*) AS entry_count, COALESCE(SUM(entries.duration_minutes), 0) AS duration_minutes')
            ->groupBy('entries.tracker_id', 'logged_date')->toBase()->cursor() as $row) {
            $date = $row->logged_date;
            $current = $date >= $from->toDateString();
            $key = $current ? 'current' : 'previous';
            $daySets[$key][$date] = true;
            foreach (['entry_count', 'duration_minutes'] as $metric) {
                $daily[$date][$metric] += (int) $row->$metric;
                if ($current) {
                    $currentTotals[$metric] += (int) $row->$metric;
                    $byTracker[$row->tracker_id]['statistics'][$metric] += (int) $row->$metric;
                } else {
                    $previousTotals[$metric] += (int) $row->$metric;
                }
            }
            if ($current) {
                $trackerDays[$row->tracker_id][$date] = true;
                $category = $byTracker[$row->tracker_id]['category']['id'] ?? 0;
                $categoryDays[$category][$date] = true;
            }
        }
        $habitTrackers = $trackers->where('type', 'habit');
        $eligible = (clone $entries)->where('trackers.type', 'habit')->where('entries.streak_eligible', true);
        foreach ($this->habits->loggedActivity($eligible, $habitTrackers, $now->utc(), $previous->utc()) as [$row, $scores]) {
            if (! $scores) {
                continue;
            }
            $date = CarbonImmutable::parse($row->created_at, 'UTC')->setTimezone($timezone)->toDateString();
            $daily[$date]['eligible_attempts']++;
            if ($date >= $from->toDateString()) {
                $currentTotals['eligible_attempts']++;
                $byTracker[$row->tracker_id]['statistics']['eligible_attempts']++;
            } else {
                $previousTotals['eligible_attempts']++;
            }
        }
        $currentTotals['activity_days'] = count($daySets['current']);
        $previousTotals['activity_days'] = count($daySets['previous']);
        foreach ($byTracker as $id => &$row) {
            $row['statistics']['activity_days'] = count($trackerDays[$id] ?? []);
        }
        unset($row);
        $scoring = $this->scoring($habitTrackers, $previous, $from, $until, $now);
        $categories = [];
        foreach ($byTracker as $row) {
            $id = $row['category']['id'] ?? 0;
            $categories[$id] ??= ['category' => $row['category'], 'statistics' => $this->emptyTotals()];
            foreach (['entry_count', 'duration_minutes', 'eligible_attempts'] as $metric) {
                $categories[$id]['statistics'][$metric] += $row['statistics'][$metric];
            }
            $categories[$id]['statistics']['activity_days'] = count($categoryDays[$id] ?? []);
        }
        $rows = collect(array_values($byTracker))->sortByDesc('statistics.entry_count')->values();
        $page = (int) ($filters['tracker_page'] ?? 1);
        $comparisons = [];
        foreach ($currentTotals as $metric => $value) {
            $comparisons[$metric] = $this->change($value, $previousTotals[$metric]);
        }

        $selected = isset($filters['tracker_id']) ? $trackers->first() : null;
        $habitStreak = $selected?->isHabit() ? $this->habits->summary($selected)['streak'] : null;

        return [
            'timezone' => $timezone, 'local_today' => $now->toDateString(),
            'period' => ['from' => $from->toDateString(), 'to' => $until->subDay()->toDateString(), 'days' => $length],
            'previous_period' => ['from' => $previous->toDateString(), 'to' => $from->subDay()->toDateString(), 'days' => $length],
            'statistics' => $currentTotals, 'previous_statistics' => $previousTotals, 'changes' => $comparisons,
            'habit_periods' => $scoring, 'interval' => $interval,
            'timeline' => $this->timeline($daily, $from, $until, $interval),
            'progress' => $this->progress($daily, $from, $until, $scoring, $habitStreak),
            'trackers' => ['data' => $rows->slice(($page - 1) * 12, 12)->values()->all(),
                'page' => $page, 'last_page' => max(1, (int) ceil($rows->count() / 12)), 'total' => $rows->count()],
            'categories' => array_values($categories),
        ];
    }

    private function window(array $filters, CarbonImmutable $now): array
    {
        $today = $now->startOfDay();
        $range = $filters['range'] ?? '30';
        if (in_array($range, ['day', 'week', 'month', 'year'], true)) {
            $anchor = isset($filters['on']) ? CarbonImmutable::parse($filters['on'], $now->timezone)->startOfDay() : $today;
            if ($anchor->gt($today) || $anchor->year < 1900) {
                throw ValidationException::withMessages(['on' => 'Choose a calendar date from 1900 through today in your account timezone.']);
            }

            [$start, $end] = match ($range) {
                'week' => [$anchor->startOfWeek(CarbonImmutable::MONDAY), $anchor->startOfWeek(CarbonImmutable::MONDAY)->addWeek()],
                'month' => [$anchor->startOfMonth(), $anchor->startOfMonth()->addMonth()],
                'year' => [$anchor->startOfYear(), $anchor->startOfYear()->addYear()],
                default => [$anchor, $anchor->addDay()],
            };

            return [$start, $end->min($today->addDay())];
        }

        $from = $range === 'custom' ? CarbonImmutable::parse($filters['from'], $now->timezone) : $today->subDays((int) $range - 1);
        $until = $range === 'custom' ? CarbonImmutable::parse($filters['to'], $now->timezone)->addDay() : $today->addDay();
        if ($from->gte($until) || $until->gt($today->addDay()) || $from->diffInDays($until) > 90 || $from->year < 1900) {
            throw ValidationException::withMessages(['from' => 'Choose 1–90 days ending no later than today in your account timezone.']);
        }

        return [$from, $until];
    }

    private function emptyTotals(): array
    {
        return ['entry_count' => 0, 'activity_days' => 0, 'duration_minutes' => 0, 'eligible_attempts' => 0];
    }

    private function change(int $current, int $previous): array
    {
        return ['difference' => $current - $previous,
            'percentage' => $previous === 0 ? null : round(($current - $previous) / $previous * 100, 2),
            'state' => $previous === 0 ? ($current === 0 ? 'no_activity' : 'new_activity') : 'comparable'];
    }

    private function timeline(array $daily, CarbonImmutable $from, CarbonImmutable $until, string $interval): array
    {
        $buckets = [];
        for ($day = $from; $day->lt($until); $day = $day->addDay()) {
            $start = match ($interval) {
                'week' => $day->startOfWeek(CarbonImmutable::MONDAY)->max($from),
                'month' => $day->startOfMonth()->max($from),
                'year' => $day->startOfYear()->max($from),
                default => $day,
            };
            $key = $start->toDateString();
            $buckets[$key] ??= ['from' => $key, 'to' => $key] + $this->emptyTotals();
            $record = $daily[$day->toDateString()];
            $buckets[$key]['to'] = $day->toDateString();
            foreach ($record as $metric => $value) {
                $buckets[$key][$metric] += $value;
            }
            $buckets[$key]['activity_days'] += (int) ($record['entry_count'] > 0);
        }

        return array_values($buckets);
    }

    private function progress(array $daily, CarbonImmutable $from, CarbonImmutable $until, array $scoring, ?array $habitStreak): array
    {
        $heatmap = [];
        $activeDays = $endingRun = $longestRun = 0;
        for ($day = $from; $day->lt($until); $day = $day->addDay()) {
            $date = $day->toDateString();
            $record = $daily[$date];
            $active = $record['entry_count'] > 0;
            $heatmap[] = ['date' => $date] + $record;
            $activeDays += (int) $active;
            $endingRun = $active ? $endingRun + 1 : 0;
            $longestRun = max($longestRun, $endingRun);
        }

        $rates = [];
        foreach ($scoring as $unit => $periods) {
            $rates[$unit] = [
                'percent' => $this->completionRate($periods['completed'], $periods['failed']),
                'previous_percent' => $this->completionRate($periods['previous_completed'], $periods['previous_failed']),
            ];
        }

        return [
            'heatmap' => $heatmap,
            'consistency' => ['active_days' => $activeDays, 'inactive_days' => count($heatmap) - $activeDays],
            'logging_streak' => ['ending_run_days' => $endingRun, 'longest_run_days' => $longestRun],
            'habit_streak' => $habitStreak,
            'habit_completion_rates' => $rates,
        ];
    }

    private function completionRate(int $completed, int $failed): ?float
    {
        $resolved = $completed + $failed;

        return $resolved > 0 ? round(100 * $completed / $resolved, 2) : null;
    }

    private function scoring(Collection $trackers, CarbonImmutable $previous, CarbonImmutable $from, CarbonImmutable $until, CarbonImmutable $now): array
    {
        $result = [];
        foreach (['day', 'week', 'month'] as $unit) {
            $result[$unit] = ['completed' => 0, 'failed' => 0, 'previous_completed' => 0, 'previous_failed' => 0,
                'completed_change' => $this->change(0, 0), 'failed_change' => $this->change(0, 0)];
        }
        if ($trackers->isEmpty()) {
            return $result;
        }
        // Enclose both windows in complete tracker-local months and Sunday weeks. Scoring
        // needs attempts outside a selected range when a frequency period crosses its edge.
        $first = $previous->startOfMonth()->subWeek()->toDateString();
        $last = $until->startOfMonth()->addMonth()->addWeek()->toDateString();
        $rules = HabitRuleVersion::whereIn('tracker_id', $trackers->pluck('id'))->where('effective_from', '<', $last)
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>', $first))
            ->orderBy('effective_from')->get()->groupBy('tracker_id');
        $pauses = $this->interruptions->forTrackers($trackers, $now->utc(), CarbonImmutable::parse($first, 'UTC')->subDays(2));
        $today = $trackers->mapWithKeys(fn ($tracker) => [$tracker->id => $now->setTimezone($tracker->timezone)->startOfDay()])->all();
        $entries = $this->access->scopeEntries(Entry::query(), false)
            ->whereIn('tracker_id', $trackers->pluck('id'))->where('activity_date', '>=', $first)->where('activity_date', '<', $last);
        $activity = $this->habits->activity($entries, $rules, $pauses, $today, $now->utc());
        foreach ($trackers as $tracker) {
            foreach ($rules[$tracker->id] ?? [] as $rule) {
                $date = CarbonImmutable::parse(max($rule->effective_from->toDateString(), $first), $tracker->timezone);
                $limit = min($last, $rule->effective_to?->toDateString() ?? $last, $today[$tracker->id]->addDay()->toDateString());
                while ($date->toDateString() < $limit) {
                    $period = $this->streaks->period($rule, $date, $today[$tracker->id], $activity[$tracker->id] ?? [], $pauses[$tracker->id]);
                    $end = CarbonImmutable::parse($period['effective_end_exclusive'], $tracker->timezone);
                    $assigned = $end->subDay()->toDateString();
                    if ($assigned >= $previous->toDateString() && $assigned < $until->toDateString()
                        && in_array($period['status'], ['completed', 'failed'], true)) {
                        $key = ($assigned < $from->toDateString() ? 'previous_' : '').$period['status'];
                        $result[$period['unit']][$key]++;
                    }
                    $date = $end;
                }
            }
        }
        foreach ($result as &$period) {
            $period['completed_change'] = $this->change($period['completed'], $period['previous_completed']);
            $period['failed_change'] = $this->change($period['failed'], $period['previous_failed']);
        }
        unset($period);

        return $result;
    }
}
