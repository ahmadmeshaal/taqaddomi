<?php

namespace Database\Seeders;

use App\Models\Admin\Admin;
use Database\Seeders\Demo\Accounts;
use Database\Seeders\Demo\Commerce;
use Database\Seeders\Demo\Community;
use Database\Seeders\Demo\Dataset;
use Database\Seeders\Demo\Learning;
use Database\Seeders\Demo\Moderation;
use Database\Seeders\Demo\Operations;
use Database\Seeders\Demo\PrivateMedia;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $connection = DB::connection();
        $target = config('demo.database');
        $testing = app()->environment('testing') && $connection->getName() === 'tests'
            && preg_match('/^taqaddomi_(testing|prompt08_test_[a-f0-9]{10})$/D', (string) $target)
            && (($connection->getDriverName() === 'sqlite' && $connection->getDatabaseName() === storage_path('testing.sqlite'))
                || (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true) && $connection->getDatabaseName() === $target));
        $demo = app()->environment('demo') && ! app()->configurationIsCached() && $target === 'taqaddomi_demo'
            && $connection->getDatabaseName() === $target;
        if ((! $testing && ! $demo)
            || (! $testing && ! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true))
            || ($connection->getDriverName() !== 'sqlite' && $connection->selectOne('SELECT DATABASE() AS db')->db !== $target)) {
            throw new RuntimeException('Demo seeding requires a matching, explicitly authorized isolated database.');
        }

        $lock = 'seed:'.$target;
        if ($connection->getDriverName() !== 'sqlite' && (int) $connection->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->acquired !== 1) {
            throw new RuntimeException('Another demo seed is running.');
        }
        $previousTime = Carbon::getTestNow();
        try {
            if (DB::table('users')->exists() || DB::table('admins')->where('username', 'like', 'demo.review%')->exists()) {
                throw new RuntimeException('Existing or partial dataset detected. Use a new dedicated database.');
            }
            if (Admin::count() !== 1 || Admin::superAdmins()->count() !== 1 || ($demo && ! Admin::superAdmins()->active()->whereHas('twoFactor', fn ($q) => $q->whereNotNull('confirmed_at'))->exists())) {
                throw new RuntimeException('Bootstrap exactly one Super Admin and complete trusted local TOTP enrollment first.');
            }
            $data = new Dataset;
            Carbon::setTestNow($data->reference);
            Http::preventStrayRequests();
            Mail::fake();
            Notification::fake();
            Queue::fake();
            fake()->unique(true);
            fake()->seed(config('demo.seed'));
            $this->call(CoreSeeder::class);
            foreach ([Accounts::class, PrivateMedia::class, Learning::class, Community::class, Commerce::class, Moderation::class, Operations::class] as $stage) {
                $this->command?->info('Generating '.class_basename($stage).' scenarios…');
                $connection->transaction(fn () => (new $stage)->populate($data));
            }
        } finally {
            Carbon::setTestNow($previousTime);
            if ($connection->getDriverName() !== 'sqlite') {
                $connection->selectOne('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        }
    }
}
