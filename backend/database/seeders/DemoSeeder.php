<?php

namespace Database\Seeders;

use Database\Seeders\Demo\Accounts;
use Database\Seeders\Demo\Commerce;
use Database\Seeders\Demo\Community;
use Database\Seeders\Demo\Dataset;
use Database\Seeders\Demo\Learning;
use Database\Seeders\Demo\Moderation;
use Database\Seeders\Demo\PrivateMedia;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $connection = DB::connection();
        $target = config('demo.database');
        if (! app()->environment('local', 'testing') || ! is_string($target)
            || ! preg_match('/^taqaddomi_(demo|testing|prompt08_test_[a-f0-9]{10})$/D', $target)
            || (app()->environment('testing') && $target === 'taqaddomi_demo')
            || ! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
            || $connection->getDatabaseName() !== $target
            || $connection->selectOne('SELECT DATABASE() AS db')->db !== $target) {
            throw new RuntimeException('Demo seeding requires a matching, explicitly authorized isolated database.');
        }

        $lock = 'seed:'.$target;
        if ((int) $connection->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->acquired !== 1) {
            throw new RuntimeException('Another demo seed is running.');
        }
        $previousTime = Carbon::getTestNow();
        try {
            if (DB::table('users')->exists() || DB::table('admins')->where('username', 'like', 'demo.review%')->exists()) {
                throw new RuntimeException('Existing or partial dataset detected. Use a new dedicated database.');
            }
            $data = new Dataset;
            Carbon::setTestNow($data->reference);
            fake()->seed(config('demo.seed'));
            $this->call(CoreSeeder::class);
            foreach ([Accounts::class, PrivateMedia::class, Learning::class, Community::class, Commerce::class, Moderation::class] as $stage) {
                $connection->transaction(fn () => (new $stage)->populate($data));
            }
        } finally {
            Carbon::setTestNow($previousTime);
            $connection->selectOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }
}
