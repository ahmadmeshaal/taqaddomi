<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

class GenerateDemo extends Command
{
    protected $signature = 'demo:generate {--profile=standard} {--seed=1708} {--reference=} {--confirm-database=} {--check-target : Validate the connection without writing records}';

    protected $description = 'Generate fictional scenarios only in an explicitly isolated demo database (never resets data)';

    public function handle(): int
    {
        if (! app()->environment('demo') || app()->configurationIsCached()
            || $this->option('confirm-database') !== 'taqaddomi_demo'
            || config('demo.database') !== 'taqaddomi_demo'
            || DB::connection()->getDatabaseName() !== 'taqaddomi_demo'
            || ! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->error('Requires uncached APP_ENV=demo and matching DEMO_DATABASE/DB_DATABASE/--confirm-database=taqaddomi_demo.');

            return self::FAILURE;
        }
        try {
            $selected = DB::connection()->selectOne('SELECT DATABASE() AS db')->db;
        } catch (Throwable) {
            $this->error('Cannot verify the isolated demo database connection.');

            return self::FAILURE;
        }
        if ($selected !== 'taqaddomi_demo') {
            $this->error('The server selected a different database.');

            return self::FAILURE;
        }
        if ($this->option('check-target')) {
            $this->info('Verified isolated demo target: taqaddomi_demo. No records written.');

            return self::SUCCESS;
        }
        if (! preg_match('/^\d{1,9}$/D', (string) $this->option('seed'))) {
            $this->error('Seed must be a nonnegative integer of at most nine digits.');

            return self::FAILURE;
        }
        config(['demo.size' => $this->option('profile'), 'demo.seed' => (int) $this->option('seed'),
            'demo.reference' => $this->option('reference') ?: now()->toDateString()]);
        try {
            $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
            $rows = [];
            foreach (array_keys(config('demo.counts')) as $table) {
                $rows[] = [$table, DB::table($table)->count()];
            }
            foreach (['categories', 'tags', 'admin_broadcasts', 'admin_broadcast_deliveries'] as $table) {
                $rows[] = [$table, DB::table($table)->count()];
            }
            $this->table(['Table', 'Actual total'], $rows);
            $this->info('Historical simulation only. No jobs or external delivery were executed.');

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error('Generation refused or failed; inspect the isolated database before retrying.');
            if ($error instanceof \InvalidArgumentException || ($error instanceof \RuntimeException && ! $error instanceof QueryException)) {
                $this->error($error->getMessage());
            }

            return self::FAILURE;
        }
    }
}
