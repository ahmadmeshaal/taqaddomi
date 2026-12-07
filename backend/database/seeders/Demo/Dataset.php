<?php

namespace Database\Seeders\Demo;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class Dataset
{
    public readonly CarbonImmutable $reference;

    public Collection $users;

    public Collection $publicUsers;

    public Collection $admins;

    public Collection $trackers;

    public Collection $publicTrackers;

    public Collection $posts;

    public Collection $creators;

    public Collection $books;

    public Collection $products;

    public Collection $versions;

    public array $images = [];

    public array $documents = [];

    public function __construct()
    {
        if (! in_array(config('demo.size'), ['small', 'standard', 'large'], true)) {
            throw new InvalidArgumentException('DEMO_SIZE must be small, standard or large.');
        }
        $reference = config('demo.reference');
        if (! is_string($reference) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $reference)
            || ! CarbonImmutable::hasFormatWithModifiers($reference, '!Y-m-d')
            || CarbonImmutable::createFromFormat('!Y-m-d', $reference)->format('Y-m-d') !== $reference) {
            throw new InvalidArgumentException('Reference must be a real YYYY-MM-DD calendar date.');
        }
        $this->reference = CarbonImmutable::createFromFormat('!Y-m-d', config('demo.reference'), 'UTC')->setTime(12, 0);
    }

    public function count(string $table): int
    {
        return config('demo.counts')[$table][array_search(config('demo.size'), ['small', 'standard', 'large'], true)];
    }

    public function ago(int $days): CarbonImmutable
    {
        return $this->reference->subDays($days);
    }

    public function uuid(string $scope, int $index): string
    {
        $hex = hash('sha256', config('demo.seed').':'.$scope.':'.$index);

        return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-4'.substr($hex, 13, 3).'-8'.substr($hex, 17, 3).'-'.substr($hex, 20, 12);
    }

    public function stamp(int $days): array
    {
        $time = $this->ago($days);

        return ['created_at' => $time, 'updated_at' => $time];
    }

    public function insert(string $table, array $rows): void
    {
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }
}
