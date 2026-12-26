<?php

namespace App\Services\Tracking;

use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Tracker;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class HabitSchedules
{
    public function begin(Tracker $tracker, array $schedule): void
    {
        $this->insert($tracker, $this->normalize($schedule), $tracker->start_date->toDateString());
    }

    // The shared tracker writer holds the owner and tracker row locks.
    public function change(Tracker $tracker, array $schedule): void
    {
        abort_unless($tracker->canAcceptEntries(), 409, 'Reopen or restore the Habit before changing its schedule.');
        $schedule = $this->normalize($schedule);
        $today = $tracker->localToday();
        $active = $tracker->habitRules()->effectiveOn($today)->lockForUpdate()->get();
        $pending = $tracker->habitRules()->whereDate('effective_from', '>', $today)->lockForUpdate()->get();
        abort_if($active->count() > 1 || $pending->count() > 1, 409, 'Existing schedule versions require reconciliation.');
        $current = $active->first();
        if ($next = $pending->first()) {
            $next->forceFill($schedule)->save();

            return;
        }

        if ($current && $this->normalize($current->only(['rule_type', 'weekdays', 'frequency_period', 'target_count'])) === $schedule) {
            return;
        }

        // Preserve the outgoing frequency window. A fixed-day rule can hand off at
        // the next incoming frequency boundary, or at the next day for fixed-day rules.
        $period = $current?->frequency_period ?? $schedule['frequency_period'];
        $effective = match ($period) {
            'week' => $today->startOfWeek(CarbonInterface::SUNDAY)->addWeek(),
            'month' => $today->startOfMonth()->addMonth(),
            default => $today->addDay(),
        };
        $effectiveDate = max($effective->toDateString(), $tracker->start_date->toDateString());

        if ($current && ($current->effective_to === null || $current->effective_to->toDateString() > $effectiveDate)) {
            $current->forceFill(['effective_to' => $effectiveDate])->save();
        }
        $this->insert($tracker, $schedule, $effectiveDate);
    }

    public function loadFor(Collection $trackers): void
    {
        $habits = $trackers->filter(fn (Tracker $tracker) => $tracker->isHabit());
        if ($habits->isEmpty()) {
            return;
        }

        // The earliest local today across tracker timezones can trail UTC by one day.
        $earliestToday = CarbonImmutable::today('UTC')->subDay()->toDateString();
        $versions = HabitRuleVersion::whereIn('tracker_id', $habits->pluck('id'))
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>', $earliestToday))
            ->orderByDesc('effective_from')->get()->groupBy('tracker_id');

        foreach ($habits as $tracker) {
            $today = $tracker->localToday()->toDateString();
            $rules = $versions->get($tracker->id, collect());
            $current = $rules->first(fn (HabitRuleVersion $rule) => $rule->effective_from->toDateString() <= $today
                && ($rule->effective_to === null || $rule->effective_to->toDateString() > $today));
            $pending = $rules->last(fn (HabitRuleVersion $rule) => $rule->effective_from->toDateString() > $today);
            $tracker->setRelation('currentHabitSchedule', $current)->setRelation('pendingHabitSchedule', $pending);
        }
    }

    private function normalize(array $schedule): array
    {
        $weekdays = isset($schedule['weekdays']) ? array_map('intval', $schedule['weekdays']) : null;
        if ($weekdays !== null) {
            sort($weekdays);
        }

        return ['rule_type' => $schedule['rule_type'], 'weekdays' => $weekdays,
            'frequency_period' => $schedule['frequency_period'] ?? null,
            'target_count' => isset($schedule['target_count']) ? (int) $schedule['target_count'] : null];
    }

    private function insert(Tracker $tracker, array $schedule, string $effectiveDate): void
    {
        $tracker->habitRules()->save((new HabitRuleVersion)->forceFill($schedule + ['effective_from' => $effectiveDate]));
    }
}
