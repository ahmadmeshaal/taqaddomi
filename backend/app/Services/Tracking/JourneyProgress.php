<?php

namespace App\Services\Tracking;

use App\Models\Account\User;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class JourneyProgress
{
    public function __construct(private JourneyEntryAccess $access) {}

    public function calendar(Tracker $tracker, ?User $viewer, bool $public, ?string $month): array
    {
        $today = $tracker->localToday();
        $startDate = $tracker->start_date->toDateString();
        $maximum = $today->format('Y-m');
        $minimum = min(substr($startDate, 0, 7), $maximum);
        $month ??= $maximum;
        if ($month < $minimum || $month > $maximum) {
            throw ValidationException::withMessages(['month' => 'Choose a month within the Journey period.']);
        }

        $first = CarbonImmutable::createFromFormat('!Y-m', $month, $tracker->timezone);
        $ownerView = ! $public && $viewer?->id === $tracker->user_id;
        $entries = $this->inPeriod($this->access->visibleTo($tracker, $viewer, $public), $tracker, $today);
        $summary = (clone $entries)->toBase()->selectRaw(
            'COUNT(*) AS entry_count, COUNT(DISTINCT DATE(activity_date)) AS activity_days,
            COALESCE(SUM(duration_minutes), 0) AS duration_minutes, MAX(DATE(activity_date)) AS latest_activity_date'
        )->first();

        $days = $entries->where('activity_date', '>=', $first->toDateString())
            ->where('activity_date', '<', $first->addMonth()->toDateString())
            ->selectRaw('DATE(activity_date) AS effective_date, COUNT(*) AS entry_count,
                SUM(CASE WHEN streak_eligible THEN 1 ELSE 0 END) AS eligible_entry_count,
                MAX(CASE WHEN visibility <> ? THEN 1 ELSE 0 END) AS contains_private', ['shared'])
            ->groupByRaw('DATE(activity_date)')->orderBy('effective_date')->toBase()->get()
            ->map(fn ($day) => [
                'date' => $day->effective_date, 'entry_count' => (int) $day->entry_count,
                'eligible_entry_count' => (int) $day->eligible_entry_count,
            ] + ($ownerView ? ['has_private_entries' => (bool) $day->contains_private] : []));

        return [
            'month' => $month, 'minimum_month' => $minimum, 'maximum_month' => $maximum,
            'start_date' => $startDate, 'local_today' => $today->toDateString(),
            'timezone' => $tracker->timezone, 'first_weekday' => $first->dayOfWeek,
            'days_in_month' => $first->daysInMonth, 'days' => $days,
            'statistics' => [
                'elapsed_days' => $tracker->elapsedDays($today),
                'entry_count' => (int) $summary->entry_count,
                'activity_days' => (int) $summary->activity_days,
                'duration_minutes' => (int) $summary->duration_minutes,
                'latest_activity_date' => $summary->latest_activity_date,
            ],
        ];
    }

    public function inPeriod(Builder $entries, Tracker $tracker, ?CarbonImmutable $today = null): Builder
    {
        return $entries->where('activity_date', '>=', $tracker->start_date->toDateString())
            ->where('activity_date', '<', ($today ?? $tracker->localToday())->addDay()->toDateString());
    }

    public function addCardCounts(LengthAwarePaginator $page, bool $public): void
    {
        $this->loadCardCounts(new Collection($page->items()), $public);
    }

    public function loadCardCounts(Collection $all, bool $public): void
    {
        $trackers = $all->filter(fn (Tracker $tracker) => $tracker->isJourney());
        if ($all->isEmpty()) {
            return;
        }
        $restricted = $this->access->restrictedTargets('tracker')->whereIn('target_id', $all->modelKeys())->pluck('target_id')->all();
        foreach ($all as $tracker) {
            $tracker->setAttribute('entry_access_restricted', in_array($tracker->id, $restricted, true));
        }
        $trackersWithHistory = $trackers->reject(fn (Tracker $tracker) => $tracker->entry_access_restricted);
        if ($trackersWithHistory->isEmpty()) {
            return;
        }
        $counts = $this->access->scopeEntries(Entry::query(), $public)
            ->whereIn('tracker_id', $trackersWithHistory->modelKeys())
            ->where(function (Builder $periods) use ($trackersWithHistory) {
                foreach ($trackersWithHistory as $tracker) {
                    $periods->orWhere(fn (Builder $query) => $this->inPeriod($query->where('tracker_id', $tracker->id), $tracker));
                }
            })->selectRaw('tracker_id, COUNT(*) AS entry_count')->groupBy('tracker_id')->toBase()->pluck('entry_count', 'tracker_id');

        foreach ($trackers as $tracker) {
            $tracker->setAttribute('visible_entry_count', $tracker->entry_access_restricted ? null : (int) ($counts[$tracker->id] ?? 0));
        }
    }
}
