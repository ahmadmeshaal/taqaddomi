<?php

namespace App\Services\Admin\Dashboard;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AnalyticsQuery
{
    public static function between(Builder $query, string $column, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return (clone $query)->where($column, '>=', $start->utc())->where($column, '<', $end->utc());
    }

    public static function inPeriod(Builder $query, string $column, AnalyticsPeriod $period): Builder
    {
        return self::between($query, $column, $period->start, $period->end);
    }

    public static function compare(Builder $query, string $column, AnalyticsPeriod $period, string $count = '*'): array
    {
        return AnalyticsPeriod::comparison(
            self::inPeriod($query, $column, $period)->count($count),
            self::between($query, $column, $period->previousStart, $period->previousEnd)->count($count),
        );
    }

    // All SQL expressions come from the analytics services. Only UTC bounds are bound dynamically.
    public static function series(
        Builder $query, string $column, AnalyticsPeriod $period, array $metrics = ['count' => 'COUNT(*)'],
        ?string $granularity = null,
    ): array {
        $buckets = $period->buckets($granularity);
        $union = null;
        foreach ($buckets as $index => [$start, $end]) {
            $bucket = self::between($query, $column, $start, $end)->selectRaw('? AS bucket_index', [$index]);
            foreach ($metrics as $alias => $expression) {
                $bucket->selectRaw($expression.' AS '.$alias);
            }
            $union = $union === null ? $bucket : $union->unionAll($bucket);
        }

        return $union->orderBy('bucket_index')->get()->map(static function (object $row) use ($buckets, $metrics) {
            $values = array_map(static fn ($key) => (int) $row->$key, array_keys($metrics));

            return $buckets[$row->bucket_index][2] + array_combine(array_keys($metrics), $values);
        })->all();
    }

    public static function counts(Builder $query, array $conditions): array
    {
        $query = (clone $query)->selectRaw('COUNT(*) AS total');
        foreach ($conditions as $alias => $condition) {
            $query->selectRaw('COUNT(CASE WHEN '.$condition.' THEN 1 END) AS '.$alias);
        }

        return array_map('intval', (array) $query->first());
    }

    public static function distribution(Builder $query, string $column, string $label): array
    {
        return (clone $query)->select($column.' AS '.$label)->selectRaw('COUNT(*) AS count')
            ->groupBy($column)->orderBy($column)->get()
            ->map(fn (object $row) => [$label => $row->$label, 'count' => (int) $row->count])->all();
    }

    public static function rate(int $numerator, int $denominator): ?float
    {
        return $denominator === 0 ? null : round(100 * $numerator / $denominator, 2);
    }

    public static function money(Builder $query, string $amount, string $currency, int $scale): array
    {
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $factor = 10 ** $scale;
        $expression = $sqlite ? "SUM(CAST(ROUND($amount * $factor) AS INTEGER))" : "SUM($amount)";
        $rows = (clone $query)->whereNotNull($amount)->whereNotNull($currency)
            ->select($currency.' AS currency')->selectRaw($expression.' AS amount')
            ->groupBy($currency)->orderBy($currency)->get();

        return $rows->mapWithKeys(static function (object $row) use ($sqlite, $scale) {
            if (! $sqlite) {
                [$integer, $fraction] = array_pad(explode('.', (string) $row->amount, 2), 2, '');
            } else {
                $digits = str_pad((string) $row->amount, $scale + 1, '0', STR_PAD_LEFT);
                [$integer, $fraction] = [substr($digits, 0, -$scale), substr($digits, -$scale)];
            }

            return [$row->currency => $integer.'.'.str_pad($fraction, $scale, '0')];
        })->all();
    }
}
