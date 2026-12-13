<?php

namespace App\Services\Admin\Dashboard;

use App\Models\Admin\SystemSetting;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

final class AnalyticsPeriod
{
    public const TYPES = [
        'today', 'yesterday', 'this_week', 'last_week', 'last_7_days', 'last_30_days',
        'last_90_days', 'this_month', 'last_month', 'this_year', 'custom',
    ];

    private function __construct(
        public readonly string $type,
        public readonly string $granularity,
        public readonly CarbonImmutable $now,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        public readonly CarbonImmutable $calendarEnd,
        public readonly CarbonImmutable $previousStart,
        public readonly CarbonImmutable $previousEnd,
    ) {}

    public static function platformTimezone(): string
    {
        $timezone = SystemSetting::query()->where('key', 'dashboard.timezone')->first()?->value;

        return is_string($timezone) && in_array($timezone, DateTimeZone::listIdentifiers(), true) ? $timezone : 'Asia/Amman';
    }

    public static function resolve(array $filters, CarbonImmutable $now): self
    {
        $type = $filters['period'] ?? 'last_30_days';
        $today = $now->startOfDay();
        $week = $today->startOfWeek(CarbonImmutable::SUNDAY);
        $month = $today->startOfMonth();
        $year = $today->startOfYear();
        [$start, $calendarEnd, $previousStart] = match ($type) {
            'today' => [$today, $today->addDay(), $today->subDay()],
            'yesterday' => [$today->subDay(), $today, $today->subDays(2)],
            'this_week' => [$week, $week->addWeek(), $week->subWeek()],
            'last_week' => [$week->subWeek(), $week, $week->subWeeks(2)],
            'last_7_days' => [$today->subDays(6), $today->addDay(), $today->subDays(13)],
            'last_30_days' => [$today->subDays(29), $today->addDay(), $today->subDays(59)],
            'last_90_days' => [$today->subDays(89), $today->addDay(), $today->subDays(179)],
            'this_month' => [$month, $month->addMonth(), $month->subMonth()],
            'last_month' => [$month->subMonth(), $month, $month->subMonths(2)],
            'this_year' => [$year, $year->addYear(), $year->subYear()],
            'custom' => self::custom($filters, $today),
        };

        $end = $now->min($calendarEnd);
        $days = (int) $start->diffInDays($end->startOfDay());
        $previousEnd = match (true) {
            $type === 'last_month' => $start,
            default => $previousStart->addDays($days)->setTimeFrom($end)->min($start),
        };
        $selectedDays = (int) $start->diffInDays($calendarEnd->min($today->addDay()));

        return new self($type, $filters['granularity'] ?? match (true) {
            $selectedDays <= 31 => 'day',
            $selectedDays <= 120 => 'week',
            default => 'month',
        }, $now, $start, $end, $calendarEnd, $previousStart, $previousEnd);
    }

    private static function custom(array $filters, CarbonImmutable $today): array
    {
        $start = CarbonImmutable::parse($filters['from'], $today->timezone)->startOfDay();
        $last = CarbonImmutable::parse($filters['to'], $today->timezone)->startOfDay();
        if ($last->gt($today) || $start->diffInDays($last) >= 366) {
            throw ValidationException::withMessages(['to' => 'Use at most 366 local dates, ending today or earlier.']);
        }
        $end = $last->addDay();

        return [$start, $end, $start->subDays((int) $start->diffInDays($end))];
    }

    public function metadata(): array
    {
        $lastDay = $this->calendarEnd->subDay()->min($this->now->startOfDay());

        return [
            'type' => $this->type, 'from' => $this->start->toDateString(), 'to' => $lastDay->toDateString(),
            'timezone' => $this->now->timezoneName, 'granularity' => $this->granularity,
            'start_utc' => $this->start->utc()->toIso8601String(),
            'end_exclusive_utc' => $this->end->utc()->toIso8601String(),
            'previous_start_utc' => $this->previousStart->utc()->toIso8601String(),
            'previous_end_exclusive_utc' => $this->previousEnd->utc()->toIso8601String(),
        ];
    }

    public function buckets(?string $granularity = null): array
    {
        $granularity ??= $this->granularity;
        $cursor = match ($granularity) {
            'week' => $this->start->startOfWeek(CarbonImmutable::SUNDAY),
            'month' => $this->start->startOfMonth(),
            default => $this->start,
        };
        $buckets = [];
        $lastDate = $this->calendarEnd->min($this->now->startOfDay()->addDay());
        while ($cursor->lt($lastDate)) {
            [$next, $label] = match ($granularity) {
                'week' => [$cursor->addWeek(), [
                    'week_start' => $cursor->toDateString(), 'week_end' => $cursor->addDays(6)->toDateString(),
                ]],
                'month' => [$cursor->addMonth(), ['month' => $cursor->format('Y-m')]],
                default => [$cursor->addDay(), ['date' => $cursor->toDateString()]],
            };
            $start = $cursor->max($this->start);
            $end = $next->min($this->end);
            $buckets[] = [$start, $end, $label + ['is_partial' => $start->ne($cursor) || $end->ne($next)]];
            $cursor = $next;
        }

        return $buckets;
    }

    public static function comparison(int $current, int $previous): array
    {
        $change = $current - $previous;

        return [
            'current' => $current, 'previous' => $previous, 'absolute_change' => $change,
            'percentage_change' => $previous === 0 ? null : round(100 * $change / $previous, 2),
        ];
    }
}
