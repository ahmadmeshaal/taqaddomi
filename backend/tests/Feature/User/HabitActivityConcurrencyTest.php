<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Tracker;
use App\Services\Tracking\JourneyEntries;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HabitActivityConcurrencyTest extends TestCase
{
    public function test_habit_writer_locks_the_tracker_and_retries_resolve_to_one_entry(): void
    {
        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires isolated InnoDB connections.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $owner = User::factory()->create(['auth_version' => 1]);
        $tracker = Tracker::factory()->create(['user_id' => $owner->id, 'type' => 'habit',
            'status' => 'active', 'visibility' => 'private', 'start_date' => today()->subDay(),
            'timezone' => 'UTC', 'archived_at' => null]);
        HabitRuleVersion::forceCreate(['tracker_id' => $tracker->id, 'rule_type' => 'daily', 'effective_from' => today()->subDay()]);
        config(['database.connections.habit_contender' => DB::connection()->getConfig()]);
        $contender = DB::connection('habit_contender');
        $contender->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $blocked = false;
        DB::listen(function ($event) use ($tracker, $contender, &$blocked) {
            if ($blocked || $event->connectionName === 'habit_contender' || ! str_contains(strtolower($event->sql), 'for update')
                || ! str_contains($event->sql, 'trackers')) {
                return;
            }
            try {
                $contender->table('trackers')->where('id', $tracker->id)->update(['title' => 'Competing mutation']);
            } catch (QueryException $error) {
                $this->assertSame(1205, $error->errorInfo[1]);
                $blocked = true;
            }
        });

        try {
            $entries = app(JourneyEntries::class);
            $first = $entries->save($owner, $tracker->id, ['content' => 'Read'], requestKey: 'concurrent-habit-entry-1');
            $replay = $entries->save($owner, $tracker->id, ['content' => 'Read'], requestKey: 'concurrent-habit-entry-1');
            $this->assertTrue($blocked);
            $this->assertSame($first->id, $replay->id);
            $this->assertSame(1, $tracker->entries()->count());
        } finally {
            DB::disconnect('habit_contender');
            $owner->delete();
        }
    }
}
