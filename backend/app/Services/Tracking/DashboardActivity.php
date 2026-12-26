<?php

namespace App\Services\Tracking;

use App\Models\Account\User;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DashboardActivity
{
    private const RECENT_LIMIT = 8;

    public function __construct(private JourneyEntryAccess $access, private HabitProgress $habits) {}

    public function overview(User $owner, CarbonImmutable $now, ?string $month = null, ?string $selected = null, bool $includeWeek = false): array
    {
        $today = $now->startOfDay();
        $joined = $owner->created_at->toImmutable()->setTimezone($now->timezone)->startOfDay()->min($today);
        $minimum = $joined->format('Y-m');
        $maximum = $today->format('Y-m');
        $month ??= $selected ? substr($selected, 0, 7) : $maximum;
        if ($month < $minimum || $month > $maximum) {
            throw ValidationException::withMessages(['month' => 'Choose a month within your account activity period.']);
        }
        if ($selected !== null && (substr($selected, 0, 7) !== $month || $selected < $joined->toDateString() || $selected > $today->toDateString())) {
            throw ValidationException::withMessages(['date' => 'Choose an available day in the displayed month.']);
        }

        $first = CarbonImmutable::createFromFormat('!Y-m', $month, $now->timezone);
        $week = $today->startOfWeek(CarbonImmutable::MONDAY);
        $entries = $this->authorizedEntries($owner, $now->utc());
        $from = ($includeWeek ? $first->min($week) : $first)->max($joined);
        $until = $first->addMonth()->min($today->addDay());
        $window = (clone $entries)->where('entries.created_at', '>=', $from->utc())
            ->where('entries.created_at', '<', $until->utc());
        $habitIds = (clone $window)->where('trackers.type', 'habit')->where('entries.streak_eligible', true)->select('entries.tracker_id');
        $habits = Tracker::whereIn('id', $habitIds->toBase())->get(['id', 'user_id', 'timezone', 'status', 'archived_at', 'completed_at']);

        $daily = [];
        foreach ($this->habits->loggedActivity($window, $habits, $now->utc()) as [$row, $eligible]) {
            $date = CarbonImmutable::parse($row->created_at, 'UTC')->setTimezone($now->timezone)->toDateString();
            $daily[$date] ??= ['entry_count' => 0, 'eligible_attempts' => 0, 'duration_minutes' => 0];
            $daily[$date]['entry_count']++;
            $daily[$date]['eligible_attempts'] += (int) $eligible;
            $daily[$date]['duration_minutes'] += (int) $row->duration_minutes;
        }

        $days = [];
        $totals = ['entry_count' => 0, 'eligible_attempts' => 0, 'activity_days' => 0, 'duration_minutes' => 0];
        for ($day = $first; $day->lt($first->addMonth()); $day = $day->addDay()) {
            $cell = $this->day($day, $today, $joined, $daily);
            $days[] = $cell;
            $totals['entry_count'] += $cell['entry_count'];
            $totals['eligible_attempts'] += $cell['eligible_attempts'];
            $totals['activity_days'] += (int) ($cell['entry_count'] > 0);
            $totals['duration_minutes'] += $cell['duration_minutes'];
        }

        $result = [
            'timezone' => $now->timezoneName, 'local_today' => $today->toDateString(), 'selected_date' => $selected,
            'calendar' => ['month' => $month, 'minimum_month' => $minimum, 'maximum_month' => $maximum,
                'first_weekday' => $first->dayOfWeek, 'days' => $days],
            'statistics' => $totals,
            'recent' => $this->recent($entries, $now, $joined, $selected),
        ];
        if ($includeWeek) {
            for ($offset = 0; $offset < 7; $offset++) {
                $result['week'][] = $this->day($week->addDays($offset), $today, $joined, $daily);
            }
        }

        return $result;
    }

    private function day(CarbonImmutable $day, CarbonImmutable $today, CarbonImmutable $joined, array $daily): array
    {
        $date = $day->toDateString();
        $state = match (true) {
            $day->gt($today) => 'future',
            $day->lt($joined) => 'unavailable',
            default => isset($daily[$date]) ? 'recorded' : 'empty',
        };

        return ['date' => $date, 'state' => $state] + ($daily[$date] ?? [
            'entry_count' => 0, 'eligible_attempts' => 0, 'duration_minutes' => 0,
        ]);
    }

    public function authorizedEntries(User $owner, CarbonImmutable $now): Builder
    {
        // Build one predicate per distinct local date, even when trackers have many timezones.
        $timezones = $owner->trackers()->distinct()->pluck('timezone')->groupBy(
            fn (string $timezone) => $now->setTimezone($timezone)->addDay()->toDateString(),
        );

        return $this->access->scopeEntries(Entry::query(), false)
            ->join('trackers', 'trackers.id', '=', 'entries.tracker_id')
            ->where('trackers.user_id', $owner->id)->whereIn('trackers.type', ['journey', 'habit'])
            ->whereNotIn('trackers.id', $this->access->restrictedTargets('tracker'))
            ->whereColumn('entries.activity_date', '>=', 'trackers.start_date')
            ->where('entries.created_at', '<=', $now)
            ->where(function (Builder $dates) use ($timezones) {
                if ($timezones->isEmpty()) {
                    $dates->whereRaw('1 = 0');
                }
                foreach ($timezones as $exclusive => $zones) {
                    $dates->orWhere(fn (Builder $date) => $date->whereIn('trackers.timezone', $zones)
                        ->where('entries.activity_date', '<', $exclusive));
                }
            });
    }

    private function recent(Builder $entries, CarbonImmutable $now, CarbonImmutable $joined, ?string $date): array
    {
        if ($date !== null) {
            $day = CarbonImmutable::parse($date, $now->timezone)->startOfDay();
            $entries->where('entries.created_at', '>=', $day->utc())
                ->where('entries.created_at', '<', $day->addDay()->utc());
        }

        return $entries->where('entries.created_at', '>=', $joined->utc())
            ->latest('entries.created_at')->latest('entries.id')->limit(self::RECENT_LIMIT)
            ->toBase()->get(['entries.id', 'entries.title', 'entries.content', 'entries.created_at', 'entries.activity_date',
                'entries.original_local_date', 'entries.is_habit_check_in', 'entries.tracker_id', 'trackers.title as tracker_title', 'trackers.type'])
            ->map(fn (object $entry) => [
                'id' => (int) $entry->id, 'tracker_id' => (int) $entry->tracker_id, 'tracker_title' => $entry->tracker_title,
                'tracker_type' => $entry->type, 'title' => $entry->title, 'summary' => Str::limit($entry->content ?? '', 140),
                'check_in' => (bool) $entry->is_habit_check_in,
                'logged_date' => CarbonImmutable::parse($entry->created_at, 'UTC')->setTimezone($now->timezone)->toDateString(),
                'activity_date' => substr($entry->activity_date, 0, 10),
                'backdated' => substr($entry->activity_date, 0, 10) < substr($entry->original_local_date, 0, 10),
            ])->all();
    }
}
