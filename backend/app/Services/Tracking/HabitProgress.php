<?php

namespace App\Services\Tracking;

use App\Models\Tracking\Entry;
use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Tracker;
use App\Services\Admin\ModerationContentAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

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
        $entries = $this->inWindow($tracker->entries()->getQuery(), $tracker, $today);
        $activity = $this->activity($entries, collect([$tracker->id => $rules]), [$tracker->id => $pauses], [$tracker->id => $today], $now);

        $days = $activity[$tracker->id] ?? [];

        return $this->summarize($tracker, $rules, $pauses, $days, $now, $today) + ['statistics' => [
            'entry_count' => array_sum(array_column($days, 'entries')),
            'eligible_attempts' => array_sum(array_column($days, 'eligible')),
            'activity_days' => count($days),
            'duration_minutes' => array_sum(array_column($days, 'minutes')),
        ]];
    }

    public function addCardSummaries(Collection $trackers): void
    {
        $habits = $trackers->filter(fn (Tracker $tracker) => $tracker->isHabit() && ! $tracker->entry_access_restricted);
        if ($habits->isEmpty()) {
            return;
        }
        $now = CarbonImmutable::now('UTC');
        $today = $habits->mapWithKeys(fn (Tracker $tracker) => [$tracker->id => $now->setTimezone($tracker->timezone)->startOfDay()])->all();
        $rules = HabitRuleVersion::whereIn('tracker_id', $habits->pluck('id'))->whereDate('effective_from', '<=', max(array_map(fn (CarbonImmutable $day) => $day->toDateString(), $today)))
            ->orderBy('effective_from')->get()->groupBy('tracker_id');
        $pauses = $this->interruptions->forTrackers($habits, $now);
        $entries = Entry::query()->where(function (Builder $query) use ($habits, $today) {
            foreach ($habits as $tracker) {
                $query->orWhere(fn (Builder $period) => $this->inWindow($period->where('tracker_id', $tracker->id), $tracker, $today[$tracker->id]));
            }
        });
        $activity = $this->activity($entries, $rules, $pauses, $today, $now);

        foreach ($habits as $tracker) {
            $id = $tracker->id;
            $versions = ($rules[$id] ?? collect())->filter(fn (HabitRuleVersion $rule) => $rule->effective_from->toDateString() <= $today[$id]->toDateString());
            $summary = $this->summarize($tracker, $versions, $pauses[$id], $activity[$id] ?? [], $now, $today[$id]);
            $tracker->setAttribute('habit_progress', array_intersect_key($summary, array_flip(['state', 'period', 'streak'])));
        }
    }

    private function inWindow(Builder $entries, Tracker $tracker, CarbonImmutable $today): Builder
    {
        return $entries->where('activity_date', '>=', $tracker->start_date->toDateString())
            ->where('activity_date', '<', $today->addDay()->toDateString());
    }

    private function summarize(Tracker $tracker, Collection $rules, array $pauses, array $activity, CarbonImmutable $now, CarbonImmutable $today): array
    {
        $date = $today->toDateString();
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

    public function activity(Builder $entries, Collection $rulesByTracker, array $pausesByTracker, array $todayByTracker, CarbonImmutable $now): array
    {
        $rows = $this->access->scopeEntries($entries, false)->orderBy('tracker_id')->orderBy('activity_date')->orderBy('id')
            ->select(['tracker_id', 'activity_date', 'original_local_date', 'created_at', 'streak_eligible', 'habit_request_key', 'duration_minutes', 'visibility'])
            ->toBase()->cursor();

        $activity = [];
        foreach ($this->scoreRows($rows, $rulesByTracker, $pausesByTracker, $todayByTracker, $now) as [$row, $eligible]) {
            $trackerId = $row->tracker_id;
            $date = substr($row->activity_date, 0, 10);
            $activity[$trackerId][$date] ??= ['entries' => 0, 'eligible' => 0, 'minutes' => 0, 'private' => false];
            $activity[$trackerId][$date]['entries']++;
            $activity[$trackerId][$date]['eligible'] += (int) $eligible;
            $activity[$trackerId][$date]['minutes'] += (int) $row->duration_minutes;
            $activity[$trackerId][$date]['private'] = $activity[$trackerId][$date]['private'] || $row->visibility !== 'shared';
        }

        return $activity;
    }

    public function loggedActivity(Builder $entries, Collection $habits, CarbonImmutable $now, ?CarbonImmutable $from = null): iterable
    {
        $today = $habits->mapWithKeys(fn (Tracker $tracker) => [$tracker->id => $now->setTimezone($tracker->timezone)->startOfDay()])->all();
        $rules = $habits->isEmpty() ? collect() : HabitRuleVersion::whereIn('tracker_id', $habits->pluck('id'))
            ->when($from, fn ($query) => $query->where('effective_from', '<=', $now->addDays(2)->toDateString())
                ->where(fn ($ends) => $ends->whereNull('effective_to')->orWhere('effective_to', '>', $from->subDays(2)->toDateString())))
            ->orderBy('effective_from')->get()->groupBy('tracker_id');
        $pauses = $habits->isEmpty() ? [] : $this->interruptions->forTrackers($habits, $now, $from?->subDays(2)->startOfMonth()->subWeek());
        $rows = $entries->select(['entries.tracker_id', 'entries.activity_date', 'entries.original_local_date', 'entries.created_at',
            'entries.streak_eligible', 'entries.habit_request_key', 'entries.duration_minutes'])
            ->orderBy('entries.tracker_id')->orderBy('entries.activity_date')->orderBy('entries.id')->toBase()->cursor();

        return $this->scoreRows($rows, $rules, $pauses, $today, $now);
    }

    private function scoreRows(iterable $rows, Collection $rulesByTracker, array $pausesByTracker, array $todayByTracker, CarbonImmutable $now): iterable
    {
        $trackerId = null;
        $ruleIndex = 0;
        $previousDate = null;
        $cutoff = null;
        $scheduled = false;
        foreach ($rows as $row) {
            if ($trackerId !== $row->tracker_id) {
                $trackerId = $row->tracker_id;
                $rules = ($rulesByTracker[$trackerId] ?? collect())->values()->all();
                $pauses = $pausesByTracker[$trackerId] ?? [];
                $today = $todayByTracker[$trackerId] ?? null;
                $ruleIndex = 0;
                $previousDate = null;
            }
            $date = substr($row->activity_date, 0, 10);
            if ($date !== $previousDate) {
                $previousDate = $date;
                while (isset($rules[$ruleIndex + 1]) && $rules[$ruleIndex + 1]->effective_from->toDateString() <= $date) {
                    $ruleIndex++;
                }
                $rule = $rules[$ruleIndex] ?? null;
                $scheduled = false;
                $cutoff = null;
                if ($today && $rule && $rule->effective_from->toDateString() <= $date
                    && ($rule->effective_to === null || $rule->effective_to->toDateString() > $date)) {
                    $day = CarbonImmutable::parse($date, $today->timezone);
                    $scheduled = $this->periods->scheduled($rule, $day);
                    if ($scheduled) {
                        [, , $start, $end] = $this->streaks->window($rule, $day);
                        $cutoff = $this->interruptions->overlapping($pauses, $start, $end)[0] ?? null;
                    }
                }
            }

            $eligible = false;
            if ($scheduled && $row->streak_eligible && substr($row->original_local_date, 0, 10) === $date) {
                $written = CarbonImmutable::parse($row->created_at, 'UTC');
                // Request-keyed activity is written under the same locks as lifecycle changes.
                // A new write after a same-second interruption cannot be marked eligible.
                $eligible = $written->lte($now) && ($cutoff === null || $written->lt($cutoff)
                    || ($row->habit_request_key !== null && $written->eq($cutoff)));
            }

            yield [$row, $eligible];
        }
    }
}
