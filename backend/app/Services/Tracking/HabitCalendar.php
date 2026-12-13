<?php

namespace App\Services\Tracking;

use App\Models\Account\User;
use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Tracker;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class HabitCalendar
{
    public function __construct(
        private JourneyEntryAccess $access,
        private HabitProgress $progress,
        private HabitInterruptions $interruptions,
        private HabitStreaks $streaks,
        private HabitPeriods $periods,
    ) {}

    public function calendar(Tracker $tracker, ?User $viewer, bool $public, ?string $month): array
    {
        $now = CarbonImmutable::now('UTC');
        $today = $now->setTimezone($tracker->timezone)->startOfDay();
        $start = CarbonImmutable::parse($tracker->start_date->toDateString(), $tracker->timezone);
        $maximum = $today->format('Y-m');
        $minimum = min($start->format('Y-m'), $maximum);
        $month ??= $maximum;
        if ($month < $minimum || $month > $maximum) {
            throw ValidationException::withMessages(['month' => 'Choose a month within the Habit period.']);
        }
        $first = CarbonImmutable::createFromFormat('!Y-m', $month, $tracker->timezone);
        $end = $first->addMonth();
        $base = [
            'type' => 'habit', 'month' => $month, 'minimum_month' => $minimum, 'maximum_month' => $maximum,
            'start_date' => $start->toDateString(), 'local_today' => $today->toDateString(),
            'first_weekday' => $first->dayOfWeek, 'days_in_month' => $first->daysInMonth,
        ];

        if ($public || $viewer?->id !== $tracker->user_id) {
            $days = $this->access->visibleTo($tracker, $viewer, true)
                ->where('activity_date', '>=', $first->max($start)->toDateString())
                ->where('activity_date', '<', $end->min($today->addDay())->toDateString())
                ->selectRaw('DATE(activity_date) AS date, COUNT(*) AS entry_count')->groupByRaw('DATE(activity_date)')
                ->orderBy('activity_date')->toBase()->get()
                ->map(fn ($row) => ['date' => $row->date, 'entry_count' => (int) $row->entry_count]);

            return $base + ['days' => $days];
        }

        // Enclose the displayed month in whole Sunday-based weeks.
        [$from] = $this->periods->bounds($first, 'week');
        [, $until] = $this->periods->bounds($end->subDay(), 'week');
        $rules = $tracker->habitRules()->whereDate('effective_from', '<', $until->toDateString())
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>', $from->toDateString()))
            ->orderBy('effective_from')->get();
        $pauses = $this->interruptions->forTrackers(collect([$tracker]), $now->min($until->utc()), $from->utc())[$tracker->id];
        $entries = $tracker->entries()->getQuery()->where('activity_date', '>=', $from->max($start)->toDateString())
            ->where('activity_date', '<', $until->min($today->addDay())->toDateString());
        $activity = $this->progress->activity($entries, collect([$tracker->id => $rules]),
            [$tracker->id => $pauses], [$tracker->id => $today], $now)[$tracker->id] ?? [];

        return $base + $this->ownerMonth($first, $end, $start, $today, $rules, $pauses, $activity);
    }

    private function ownerMonth(CarbonImmutable $first, CarbonImmutable $end, CarbonImmutable $start, CarbonImmutable $today,
        iterable $rules, array $pauses, array $activity): array
    {
        $days = [];
        $windows = [];
        $series = [];
        $previousUnit = null;
        $counts = ['entry_count' => 0, 'eligible_attempts' => 0, 'activity_days' => 0, 'duration_minutes' => 0];
        foreach ($rules as $rule) {
            $unit = $this->periods->unit($rule);
            if ($unit !== $previousUnit) {
                $series[] = ['unit' => $unit, 'starts_on' => null, 'ends_before' => null, 'completed_periods' => 0, 'failed_periods' => 0];
                $previousUnit = $unit;
            }
            $this->scheduledDays($rule, $first->max($start), $end, $today, $pauses, $activity, $days, $windows, $series[array_key_last($series)]);
        }

        $cells = [];
        for ($day = $first; $day->lt($end); $day = $day->addDay()) {
            $date = $day->toDateString();
            $record = $activity[$date] ?? ['entries' => 0, 'eligible' => 0, 'minutes' => 0, 'private' => false];
            $counts['entry_count'] += $record['entries'];
            $counts['eligible_attempts'] += $record['eligible'];
            $counts['activity_days'] += (int) ($record['entries'] > 0);
            $counts['duration_minutes'] += $record['minutes'];
            $state = match (true) {
                $day->lt($start) => 'before_start',
                $day->gt($today) => 'future',
                default => 'no_schedule',
            };
            $cells[] = ($days[$date] ?? ['state' => $state]) + [
                'date' => $date, 'entry_count' => $record['entries'], 'eligible_entry_count' => $record['eligible'],
                'has_private_entries' => $record['private'],
            ];
        }

        return ['days' => $cells, 'periods' => array_values($windows), 'statistics' => $counts + [
            'series' => array_values(array_filter($series, fn (array $run) => $run['completed_periods'] || $run['failed_periods'])),
        ]];
    }

    private function scheduledDays(HabitRuleVersion $rule, CarbonImmutable $first, CarbonImmutable $end, CarbonImmutable $today,
        array $pauses, array $activity, array &$days, array &$windows, array &$run): void
    {
        $from = $first->max(CarbonImmutable::parse($rule->effective_from->toDateString(), $first->timezone));
        $until = $rule->effective_to
            ? $end->min(CarbonImmutable::parse($rule->effective_to->toDateString(), $first->timezone))
            : $end;
        if ($from->lt($until) && $from->lte($today)) {
            $run['starts_on'] ??= $from->toDateString();
            $run['ends_before'] = $until->toDateString();
        }
        $period = null;
        $last = null;
        for ($day = $from; $day->lt($until) && $day->lte($today); $day = $day->addDay()) {
            if ($last === null || $day->gte($last)) {
                $period = $this->streaks->period($rule, $day, $today, $activity, $pauses);
                $last = CarbonImmutable::parse($period['effective_end_exclusive'], $day->timezone);
                if ($last->lte($end) && in_array($period['status'], ['completed', 'failed'], true)) {
                    $run[$period['status'].'_periods']++;
                }
                if ($period['unit'] !== 'day') {
                    $windows[$period['effective_start']] = $period;
                }
            }
            $days[$day->toDateString()] = $period['unit'] === 'day'
                ? ['state' => $period['status']]
                : ['state' => 'frequency', 'period_start' => $period['effective_start']];
        }
    }
}
