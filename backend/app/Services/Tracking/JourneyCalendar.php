<?php

namespace App\Services\Tracking;

use App\Models\Account\User;
use App\Models\Tracking\Tracker;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class JourneyCalendar
{
    public function __construct(private JourneyEntryAccess $access) {}

    public function month(Tracker $tracker, ?User $viewer, ?string $month): array
    {
        $today = CarbonImmutable::today($tracker->timezone);
        $startDate = $tracker->start_date->toDateString();
        $maximum = $today->format('Y-m');
        $minimum = min(substr($startDate, 0, 7), $maximum);
        $month ??= $maximum;
        if ($month < $minimum || $month > $maximum) {
            throw ValidationException::withMessages(['month' => 'Choose a month within the Journey period.']);
        }

        $first = CarbonImmutable::createFromFormat('!Y-m', $month, 'UTC');
        $days = $this->access->visibleTo($tracker, $viewer)
            ->where('activity_date', '>=', max($startDate, $first->toDateString()))
            ->where('activity_date', '<', min($today->addDay()->toDateString(), $first->addMonth()->toDateString()))
            ->selectRaw('DATE(activity_date) AS effective_date, COUNT(*) AS entry_count')
            ->groupByRaw('DATE(activity_date)')->orderBy('effective_date')->toBase()->get()
            ->map(fn ($day) => ['date' => $day->effective_date, 'entry_count' => (int) $day->entry_count]);

        return [
            'month' => $month, 'minimum_month' => $minimum, 'maximum_month' => $maximum,
            'start_date' => $startDate, 'local_today' => $today->toDateString(),
            'timezone' => $tracker->timezone, 'first_weekday' => $first->dayOfWeek,
            'days_in_month' => $first->daysInMonth, 'days' => $days,
        ];
    }
}
