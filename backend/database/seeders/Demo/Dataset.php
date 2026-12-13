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
        if (! in_array(config('demo.size'), ['small', 'standard'], true)) {
            throw new InvalidArgumentException('DEMO_SIZE must be small or standard.');
        }
        $this->reference = CarbonImmutable::createFromFormat('!Y-m-d', config('demo.reference'), 'UTC')->setTime(12, 0);
    }

    public function count(string $table): int
    {
        return config('demo.counts')[$table][config('demo.size') === 'standard' ? 1 : 0];
    }

    public function ago(int $days): CarbonImmutable
    {
        return $this->reference->subDays($days);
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
