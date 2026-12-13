<?php

namespace App\Services\Tracking;

use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Tracker;
use App\Services\Admin\ModerationContentAccess;
use Carbon\CarbonImmutable;

class HabitProgress
{
    public function __construct(
        private JourneyEntryAccess $access,
        private HabitPeriods $periods,
        private HabitInterruptions $interruptions,
        private HabitStreaks $streaks,
    ) {}

    public function summary(Tracker $tracker): array
    {
        $now = CarbonImmutable::now('UTC');
        $today = $now->setTimezone($tracker->timezone)->startOfDay();
        $date = $today->toDateString();
        if (app(ModerationContentAccess::class)->directlyRestricted($tracker)) {
            return ['local_today' => $date, 'state' => 'paused', 'can_check_in' => false, 'schedule' => null,
                'period' => null, 'streak' => null, 'series' => []];
        }

        $rules = $tracker->habitRules()->whereDate('effective_from', '<=', $date)->orderBy('effective_from')->get();
        $pauses = $this->interruptions->for($tracker, $now);
        $activity = $this->activity($tracker, $rules->all(), $pauses, $now, $today);
        $rule = $rules->last(fn (HabitRuleVersion $rule) => $rule->effective_to === null || $rule->effective_to->toDateString() > $date);
        $series = $this->streaks->series($rules, $today, $activity, $pauses);
        $current = $series[array_key_last($series)] ?? null;
        $writable = $tracker->canAcceptEntries() && $date >= $tracker->start_date->toDateString();
        if (! $writable) {
            foreach ($pauses as [$start, $end]) {
                if ($start->lte($now) && ($end === null || $end->gt($now))) {
                    $pausedOn = $start->setTimezone($tracker->timezone)->toDateString();
                    $current = collect($series)->last(fn (array $run) => $run['starts_on'] <= $pausedOn
                        && ($run['ends_before'] === null || $run['ends_before'] > $pausedOn)) ?? $current;
                    break;
                }
            }
        }

        return [
            'local_today' => $date,
            'state' => ! $writable ? 'paused' : ($rule ? 'active' : 'no_schedule'),
            'can_check_in' => $writable,
            'schedule' => $rule ? $rule->only(['rule_type', 'weekdays', 'frequency_period', 'target_count'])
                + ['effective_from' => $rule->effective_from->toDateString(), 'effective_to' => $rule->effective_to?->toDateString()] : null,
            'period' => $rule ? $this->streaks->period($rule, $today, $today, $activity, $pauses) : null,
            'streak' => $rule ? $current : null,
            'series' => $series,
        ];
    }

    private function activity(Tracker $tracker, array $rules, array $pauses, CarbonImmutable $now, CarbonImmutable $today): array
    {
        $rows = $this->access->scopeEntries($tracker->entries()->getQuery(), false)
            ->where('activity_date', '>=', $tracker->start_date->toDateString())
            ->where('activity_date', '<', $today->addDay()->toDateString())
            ->orderBy('activity_date')->orderBy('id')
            ->select(['activity_date', 'original_local_date', 'created_at', 'streak_eligible', 'habit_request_key'])->toBase()->cursor();

        $activity = [];
        $ruleIndex = 0;
        $previousDate = null;
        $cutoff = null;
        $scheduled = false;
        foreach ($rows as $row) {
            $date = substr($row->activity_date, 0, 10);
            if ($date !== $previousDate) {
                $previousDate = $date;
                while (isset($rules[$ruleIndex + 1]) && $rules[$ruleIndex + 1]->effective_from->toDateString() <= $date) {
                    $ruleIndex++;
                }
                $rule = $rules[$ruleIndex] ?? null;
                $day = CarbonImmutable::parse($date, $today->timezone);
                $scheduled = $rule && $rule->effective_from->toDateString() <= $date
                    && ($rule->effective_to === null || $rule->effective_to->toDateString() > $date)
                    && $this->periods->scheduled($rule, $day);
                $cutoff = null;
                if ($scheduled) {
                    [, , $start, $end] = $this->streaks->window($rule, $day);
                    $cutoff = $this->interruptions->overlapping($pauses, $start, $end)[0] ?? null;
                }
                $activity[$date] = ['entries' => 0, 'eligible' => 0];
            }

            $activity[$date]['entries']++;
            if ($scheduled && $row->streak_eligible && substr($row->original_local_date, 0, 10) === $date) {
                $written = CarbonImmutable::parse($row->created_at, 'UTC');
                // Request-keyed activity is written under the same locks as lifecycle changes.
                // A new write after a same-second interruption cannot be marked eligible.
                if ($written->lte($now) && ($cutoff === null || $written->lt($cutoff)
                    || ($row->habit_request_key !== null && $written->eq($cutoff)))) {
                    $activity[$date]['eligible']++;
                }
            }
        }

        return $activity;
    }
}
