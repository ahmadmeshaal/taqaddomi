<?php

// Temporary live-browser fixtures only. Never run against development or demo databases.
use App\Models\Account\User;
use App\Models\Tracking\Category;
use App\Models\Tracking\Entry;
use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Tracker;
use App\Services\Account\UserProfiles;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$connection = DB::connection();
$actual = $connection->selectOne('SELECT DATABASE() AS db, @@port AS port');
if (! $app->environment('analytics_integration') || $app->configurationIsCached()
    || $actual->db !== 'taqaddomi_analytics_integration' || (int) $actual->port !== 33335
    || config('database.connections.'.config('database.default').'.host') !== '127.0.0.1'
    || config('mail.default') !== 'array' || config('queue.default') !== 'sync') {
    throw new RuntimeException('Use the uncached isolated analytics environment on port 33335, with local mail and queue.');
}
Artisan::call('migrate', ['--force' => true]);
if (User::exists()) {
    throw new RuntimeException('Fixture database is already populated; no replacement is authorized.');
}
$category = Category::factory()->create(['name_en' => 'Learning', 'name_ar' => 'التعلّم']);
foreach (['en', 'ar'] as $locale) {
    $owner = User::factory()->create(['full_name' => $locale === 'ar' ? 'سارة محمود' : 'Ahmad Saleh',
        'email' => 'u062-'.$locale.'@example.test', 'username' => 'u062_'.$locale,
        'password' => 'IsolatedFixture!123', 'date_of_birth' => '1990-01-01',
        'email_verified_at' => null, 'created_at' => now()->subYear()]);
    app(UserProfiles::class)->settings($owner)->update(['timezone' => 'Asia/Amman', 'locale' => $locale, 'theme' => $locale === 'ar' ? 'dark' : 'light']);
    $today = CarbonImmutable::now('Asia/Amman')->startOfDay();
    foreach (['journey', 'habit'] as $type) {
        $tracker = Tracker::factory()->create(['user_id' => $owner->id, 'type' => $type, 'timezone' => 'Asia/Amman',
            'title' => $type === 'habit' ? ($locale === 'ar' ? 'قراءة كل يوم' : 'Read every day') : ($locale === 'ar' ? 'رحلتي في التعلّم' : 'Learning Journey'),
            'start_date' => $today->subDays(100)->toDateString(), 'category_id' => $category->id]);
        if ($type === 'habit') {
            HabitRuleVersion::forceCreate(['tracker_id' => $tracker->id, 'rule_type' => 'daily', 'effective_from' => $tracker->start_date->toDateString()]);
        }
        for ($offset = 1; $offset <= 70; $offset += $type === 'habit' ? 3 : 5) {
            $date = $today->subDays($offset);
            Entry::factory()->create(['tracker_id' => $tracker->id, 'content' => 'Isolated documented learning activity',
                'created_at' => $date->addHours(12)->utc(), 'activity_date' => $date->toDateString(), 'original_local_date' => $date->toDateString(),
                'activity_timezone' => 'Asia/Amman', 'duration_minutes' => $type === 'habit' ? 10 : 25,
                'visibility' => 'private', 'streak_eligible' => true]);
        }
    }
}
echo 'Created isolated English/light and Arabic/dark account and activity fixtures; no external services used.'.PHP_EOL;
