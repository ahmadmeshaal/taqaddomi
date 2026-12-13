<?php

namespace App\Services\Tracking;

use App\Models\Tracking\HabitRuleVersion;
use Carbon\CarbonImmutable;

class HabitPeriods
{
    public function unit(HabitRuleVersion $rule): string
    {
        return $rule->rule_type === 'frequency' ? $rule->frequency_period : 'day';
    }

    public function scheduled(HabitRuleVersion $rule, CarbonImmutable $date): bool
    {
        return match ($rule->rule_type) {
            'daily', 'frequency' => true,
            'weekdays' => in_array($date->dayOfWeek, $rule->weekdays ?? [], true),
            default => false,
        };
    }

    public function bounds(CarbonImmutable $date, string $unit): array
    {
        return match ($unit) {
            'week' => [$date->startOfWeek(CarbonImmutable::SUNDAY), $date->startOfWeek(CarbonImmutable::SUNDAY)->addWeek()],
            'month' => [$date->startOfMonth(), $date->startOfMonth()->addMonth()],
            default => [$date->startOfDay(), $date->startOfDay()->addDay()],
        };
    }
}
