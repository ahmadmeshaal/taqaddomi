<?php

namespace App\Services\Tracking;

use App\Models\Tracking\HabitRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class HabitStreaks
{
    public function __construct(private HabitPeriods $periods, private HabitInterruptions $interruptions) {}

    public function window(HabitRuleVersion $rule, CarbonImmutable $date): array
    {
        [$first, $last] = $this->periods->bounds($date, $this->periods->unit($rule));
        $start = CarbonImmutable::parse($rule->effective_from->toDateString(), $date->timezone);
        $end = $rule->effective_to ? CarbonImmutable::parse($rule->effective_to->toDateString(), $date->timezone) : $last;

        return [$first, $last, $first->max($start), $last->min($end)];
    }

    public function period(HabitRuleVersion $rule, CarbonImmutable $date, CarbonImmutable $today, array $activity, array $pauses): array
    {
        $unit = $this->periods->unit($rule);
        [$first, $last, $start, $end] = $this->window($rule, $date);
        $pause = $this->interruptions->overlapping($pauses, $start, $end);
        $attempts = $entries = 0;
        for ($day = $start; $day->lt($end) && $day->lte($today); $day = $day->addDay()) {
            $key = $day->toDateString();
            $entries += $activity[$key]['entries'] ?? 0;
            $attempts += $activity[$key]['eligible'] ?? 0;
        }
        $scheduled = $this->periods->scheduled($rule, $date);
        $target = $scheduled ? ($unit === 'day' ? 1 : $rule->target_count) : null;
        $partial = ! $start->eq($first) || ! $end->eq($last);
        $status = match (true) {
            ! $scheduled => 'unscheduled',
            $attempts >= $target => 'completed',
            $pause !== null => 'skipped',
            $end->gt($today) => 'in_progress',
            $partial => 'skipped',
            default => 'failed',
        };

        return [
            'unit' => $unit, 'start' => $first->toDateString(), 'end_exclusive' => $last->toDateString(),
            'effective_start' => $start->toDateString(), 'effective_end_exclusive' => $end->toDateString(),
            'entries' => $entries, 'eligible_attempts' => $attempts, 'required_attempts' => $target,
            'partial' => $partial, 'interrupted' => $pause !== null, 'status' => $status,
        ];
    }

    public function series(Collection $rules, CarbonImmutable $today, array $activity, array $pauses): array
    {
        $series = [];
        $attemptDates = array_keys(array_filter($activity, fn (array $row) => $row['eligible'] > 0));
        $attemptIndex = 0;
        foreach ($rules as $rule) {
            $unit = $this->periods->unit($rule);
            $first = CarbonImmutable::parse($rule->effective_from->toDateString(), $today->timezone);
            $limit = $rule->effective_to ? CarbonImmutable::parse($rule->effective_to->toDateString(), $today->timezone) : $today->addDay();
            $limit = $limit->min($today->addDay());
            $index = array_key_last($series);
            if ($index === null || $series[$index]['unit'] !== $unit) {
                $series[] = ['unit' => $unit, 'starts_on' => $first->toDateString(), 'ends_before' => null, 'current' => 0, 'longest' => 0];
                $index = array_key_last($series);
            }
            $series[$index]['ends_before'] = $rule->effective_to?->toDateString();

            for ($date = $first; $date->lt($limit);) {
                while (isset($attemptDates[$attemptIndex]) && $attemptDates[$attemptIndex] < $date->toDateString()) {
                    $attemptIndex++;
                }
                if ($series[$index]['current'] === 0) {
                    // Empty periods cannot affect a zero run. Jump to the next recorded eligible day.
                    $next = $attemptDates[$attemptIndex] ?? null;
                    if ($next === null || $next >= $limit->toDateString()) {
                        break;
                    }
                    $date = CarbonImmutable::parse($next, $today->timezone);
                }

                $period = $this->period($rule, $date, $today, $activity, $pauses);
                if ($period['status'] === 'completed') {
                    $series[$index]['current']++;
                    $series[$index]['longest'] = max($series[$index]['longest'], $series[$index]['current']);
                } elseif ($period['status'] === 'failed') {
                    $series[$index]['current'] = 0;
                }

                $next = CarbonImmutable::parse($period['effective_end_exclusive'], $today->timezone);
                if ($period['status'] === 'skipped' && $period['interrupted']) {
                    [, , $start, $end] = $this->window($rule, $date);
                    [, $resume] = $this->interruptions->overlapping($pauses, $start, $end);
                    // No attempt can score in windows fully inside the same interruption.
                    $next = $resume ? $next->max($resume->setTimezone($today->timezone)->startOfDay()) : $limit;
                }
                $date = $next;
            }
        }

        return $series;
    }
}
