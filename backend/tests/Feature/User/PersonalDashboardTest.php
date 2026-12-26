<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Entry;
use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Tracker;
use App\Models\Tracking\TrackerStatusEvent;
use App\Services\Account\UserProfiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PersonalDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const DASHBOARD = '/api/v1/user/dashboard';

    private function signIn(string $utc, string $timezone = 'UTC', array $attributes = []): User
    {
        $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));
        $this->withCredentials()->withServerVariables(['REMOTE_ADDR' => '10.63.'.random_int(1, 254).'.'.random_int(1, 254)]);
        $csrf = $this->getJson('/api/v1/user/auth/csrf-token')->assertOk();
        $this->withUnencryptedCookies([config('session.cookie') => $csrf->getCookie(config('session.cookie'), false)->getValue()]);
        $owner = User::factory()->create($attributes + [
            'password' => 'Safe!Password123', 'date_of_birth' => '1990-01-01', 'created_at' => '2026-01-01 12:00:00',
        ]);
        app(UserProfiles::class)->settings($owner)->update(['timezone' => $timezone]);
        $login = $this->postJson('/api/v1/user/auth/login', ['identity' => $owner->email, 'password' => 'Safe!Password123'])->assertOk();
        $this->withUnencryptedCookies([config('session.cookie') => $login->getCookie(config('session.cookie'), false)->getValue()]);

        return $owner;
    }

    private function tracker(User $owner, array $attributes = [], ?array $rule = null): Tracker
    {
        $tracker = Tracker::factory()->create($attributes + [
            'user_id' => $owner->id, 'type' => $rule ? 'habit' : 'journey', 'status' => 'active', 'archived_at' => null,
            'visibility' => 'private', 'start_date' => '2026-12-01', 'timezone' => 'UTC',
        ]);
        if ($rule !== null) {
            HabitRuleVersion::forceCreate(['tracker_id' => $tracker->id] + $rule + ['effective_from' => $tracker->start_date->toDateString()]);
        }

        return $tracker;
    }

    private function attempt(Tracker $tracker, string $utc, array $attributes = []): Entry
    {
        $date = CarbonImmutable::parse($utc, 'UTC')->setTimezone($tracker->timezone)->toDateString();

        return Entry::factory()->create($attributes + [
            'tracker_id' => $tracker->id, 'created_at' => $utc, 'activity_date' => $date,
            'original_local_date' => $date, 'activity_timezone' => $tracker->timezone,
            'streak_eligible' => true, 'visibility' => 'private',
        ]);
    }

    public function test_empty_owner_dashboard_provides_real_zeroes_across_the_account_week(): void
    {
        $this->getJson(self::DASHBOARD)->assertUnauthorized();
        $this->getJson(self::DASHBOARD.'/activity')->assertUnauthorized();
        $owner = $this->signIn('2026-12-09 13:30:00', 'Asia/Amman');

        $this->getJson(self::DASHBOARD)
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.user.full_name', $owner->full_name)->assertJsonMissingPath('data.user.email')
            ->assertJsonPath('data.local_hour', 16)->assertJsonPath('data.tracker_counts', ['total' => 0, 'active' => 0, 'completed' => 0, 'archived' => 0])
            ->assertJsonCount(0, 'data.focus.trackers')->assertJsonCount(0, 'data.activity.recent')
            ->assertJsonPath('data.activity.week.0.date', '2026-12-07')->assertJsonPath('data.activity.week.6.state', 'future')
            ->assertJsonPath('data.activity.statistics', ['entry_count' => 0, 'eligible_attempts' => 0, 'activity_days' => 0, 'duration_minutes' => 0]);
        $this->getJson(self::DASHBOARD.'/activity?month=2027-01')->assertUnprocessable();
        $this->getJson(self::DASHBOARD.'/activity?month=2026-11&date=2026-12-09')->assertUnprocessable();
    }

    public function test_journey_only_dashboard_uses_recorded_time_for_backdated_and_lifecycle_history(): void
    {
        $owner = $this->signIn('2026-12-14 02:30:00', 'America/Los_Angeles');
        $journey = $this->tracker($owner, ['title' => 'My Journey', 'timezone' => 'Asia/Amman', 'target_date' => '2026-12-03']);
        $archived = $this->tracker($owner, ['archived_at' => now(), 'status' => 'completed']);
        $this->tracker($owner, ['status' => 'completed']);
        $past = $this->attempt($journey, '2026-12-14 01:00:00', ['activity_date' => '2026-12-10', 'streak_eligible' => false, 'duration_minutes' => 12]);
        $this->attempt($archived, '2026-12-13 22:00:00', ['duration_minutes' => 7]);
        $removed = $this->attempt($journey, '2026-12-14 01:15:00', ['duration_minutes' => 150]);
        $removed->delete();
        $this->attempt($journey, '2026-12-14 01:30:00', ['activity_date' => '2026-12-15']);
        $this->attempt($journey, '2026-12-14 03:00:00');

        $this->getJson(self::DASHBOARD)->assertOk()
            ->assertJsonPath('data.tracker_counts', ['total' => 3, 'active' => 1, 'completed' => 1, 'archived' => 1])
            ->assertJsonPath('data.focus.trackers.0.id', $journey->id)
            ->assertJsonPath('data.focus.trackers.0.day', 14)->assertJsonPath('data.focus.trackers.0.status', 'active')
            ->assertJsonCount(1, 'data.focus.trackers')->assertJsonPath('data.focus.day_requirements', 0)
            ->assertJsonPath('data.activity.local_today', '2026-12-13')->assertJsonPath('data.activity.week.6.entry_count', 2)
            ->assertJsonPath('data.activity.calendar.days.12.duration_minutes', 19)
            ->assertJsonPath('data.activity.calendar.days.13.state', 'future')
            ->assertJsonPath('data.activity.recent.0.id', $past->id)->assertJsonPath('data.activity.recent.0.activity_date', '2026-12-10')
            ->assertJsonPath('data.activity.recent.0.logged_date', '2026-12-13')->assertJsonPath('data.activity.recent.0.backdated', true)
            ->assertJsonPath('data.activity.statistics.eligible_attempts', 0);
        $this->getJson(self::DASHBOARD.'/activity?date=2026-12-13')->assertOk()->assertJsonCount(2, 'data.recent')
            ->assertJsonMissingPath('data.focus')->assertJsonMissingPath('data.week');
        $this->getJson(self::DASHBOARD.'/activity?month=2026-11&date=2026-11-30')->assertOk()
            ->assertJsonPath('data.calendar.month', '2026-11')->assertJsonCount(0, 'data.recent');
    }

    public function test_habit_only_dashboard_uses_authoritative_daily_weekday_and_frequency_periods(): void
    {
        $owner = $this->signIn('2026-12-14 02:30:00', 'America/Los_Angeles');
        $daily = $this->tracker($owner, ['timezone' => 'Asia/Amman'], ['rule_type' => 'daily']);
        $weekday = $this->tracker($owner, [], ['rule_type' => 'weekdays', 'weekdays' => [2]]);
        $weekly = $this->tracker($owner, [], ['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 2]);
        $monthly = $this->tracker($owner, [], ['rule_type' => 'frequency', 'frequency_period' => 'month', 'target_count' => 2]);
        $dailyPath = '/api/v1/user/trackers/'.$daily->id.'/check-in';
        $key = ['Idempotency-Key' => 'dashboard-private-attempt-1'];
        $entry = $this->postJson($dailyPath, [], $key)->assertCreated()->json('data.id');
        $this->postJson($dailyPath, [], $key)->assertCreated()->assertJsonPath('data.id', $entry);
        $this->attempt($weekly, '2026-12-13 18:00:00');
        $this->attempt($weekly, '2026-12-13 19:00:00');
        $this->attempt($weekday, '2026-12-14 01:00:00', ['streak_eligible' => true]);
        // A stored flag does not make a post-interruption record score.
        TrackerStatusEvent::forceCreate(['tracker_id' => $monthly->id, 'old_status' => 'active', 'new_status' => 'completed',
            'effective_date' => '2026-12-11', 'occurred_at' => '2026-12-11 09:00:00']);
        TrackerStatusEvent::forceCreate(['tracker_id' => $monthly->id, 'old_status' => 'completed', 'new_status' => 'active',
            'effective_date' => '2026-12-12', 'occurred_at' => '2026-12-12 09:00:00']);
        $this->attempt($monthly, '2026-12-13 18:00:00');

        $result = $this->getJson(self::DASHBOARD)->assertOk()
            ->assertJsonPath('data.focus.day_requirements', 1)
            ->assertJsonPath('data.focus.completed_periods', ['day' => 1, 'week' => 1, 'month' => 0])
            ->assertJsonPath('data.activity.calendar.days.12.entry_count', 5)
            ->assertJsonPath('data.activity.calendar.days.12.eligible_attempts', 3)
            ->assertJsonPath('data.activity.recent.0.check_in', true);
        $focus = collect($result->json('data.focus.trackers'))->keyBy('id');
        $this->assertSame('2026-12-14', $focus[$daily->id]['local_today']);
        $this->assertSame(1, $focus[$daily->id]['habit_progress']['streak']['current']);
        $this->assertSame('unscheduled', $focus[$weekday->id]['habit_progress']['period']['status']);
        $this->assertSame('week', $focus[$weekly->id]['habit_progress']['streak']['unit']);
        $this->assertSame('skipped', $focus[$monthly->id]['habit_progress']['period']['status']);
    }

    public function test_mixed_dashboard_refreshes_after_real_tracker_and_entry_mutations(): void
    {
        $owner = $this->signIn('2026-12-14 11:00:00', 'UTC', ['date_of_birth' => '2011-02-02', 'email_verified_at' => null]);
        $habit = $this->tracker($owner, [], ['rule_type' => 'daily']);
        $id = $this->postJson('/api/v1/user/trackers', ['type' => 'journey', 'title' => 'First Journey', 'visibility' => 'private'])
            ->assertCreated()->json('data.id');
        $entryPath = '/api/v1/user/trackers/'.$id.'/entries';
        $entryId = $this->postJson($entryPath, ['content' => 'Read a chapter', 'duration_minutes' => 18])
            ->assertCreated()->json('data.id');
        $this->getJson(self::DASHBOARD)->assertOk()->assertJsonPath('data.tracker_counts.active', 2)
            ->assertJsonPath('data.focus.trackers.0.entry_count', 1)->assertJsonPath('data.focus.trackers.1.id', $habit->id)
            ->assertJsonPath('data.activity.statistics.duration_minutes', 18)->assertJsonPath('data.activity.recent.0.summary', 'Read a chapter');
        $this->deleteJson($entryPath.'/'.$entryId)->assertNoContent();
        $this->getJson(self::DASHBOARD)->assertOk()->assertJsonPath('data.activity.statistics.entry_count', 0)
            ->assertJsonPath('data.focus.trackers.0.entry_count', 0);
    }

    public function test_private_restricted_and_foreign_activity_cannot_leak_into_dashboard_counts_or_recent_results(): void
    {
        $owner = $this->signIn('2026-12-14 12:00:00');
        $foreign = $this->tracker(User::factory()->create(), ['title' => 'Foreign private tracker']);
        $this->attempt($foreign, '2026-12-14 11:00:00', ['content' => 'Other account private activity']);
        $habit = $this->tracker($owner, [], ['rule_type' => 'daily']);
        $this->attempt($habit, '2026-12-14 11:00:00');
        $journey = $this->tracker($owner);
        $restrictedEntry = $this->attempt($journey, '2026-12-14 11:30:00', ['content' => 'Restricted record']);
        foreach ([['tracker', $habit->id], ['entry', $restrictedEntry->id]] as [$type, $id]) {
            ModerationAction::factory()->create(['target_type' => $type, 'target_id' => $id,
                'action_type' => 'restrict_distribution', 'starts_at' => now()]);
        }

        $this->getJson(self::DASHBOARD.'?user_id='.$foreign->user_id)->assertOk()
            ->assertJsonCount(2, 'data.focus.trackers')->assertJsonPath('data.focus.trackers.1.activity_restricted', true)
            ->assertJsonPath('data.focus.trackers.1.can_check_in', false)->assertJsonPath('data.focus.trackers.1.habit_progress', null)
            ->assertJsonPath('data.activity.statistics.entry_count', 0)->assertJsonCount(0, 'data.activity.recent');
        $this->getJson(self::DASHBOARD.'/activity?date=2026-12-14')->assertOk()->assertJsonCount(0, 'data.recent');
        ModerationAction::factory()->create(['target_type' => 'user', 'target_id' => $owner->id,
            'action_type' => 'suspend_account', 'starts_at' => now()]);
        $status = $this->getJson(self::DASHBOARD)->getStatusCode();
        $this->assertContains($status, [401, 403]);
    }

    public function test_focus_and_recent_limits_hold_and_scoring_reads_are_batched(): void
    {
        $owner = $this->signIn('2026-12-14 12:00:00');
        $this->tracker($owner);
        $first = $this->tracker($owner, [], ['rule_type' => 'daily']);
        $this->attempt($first, '2026-12-14 08:00:00');
        DB::enableQueryLog();
        $this->getJson(self::DASHBOARD)->assertOk();
        $small = collect(DB::getQueryLog());
        DB::disableQueryLog();

        for ($i = 0; $i < 11; $i++) {
            $this->tracker($owner);
            $habit = $this->tracker($owner, [], ['rule_type' => 'daily']);
            $this->attempt($habit, '2026-12-14 08:00:00');
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(self::DASHBOARD)->assertOk()->assertJsonCount(12, 'data.focus.trackers')
            ->assertJsonCount(8, 'data.activity.recent')->assertJsonPath('data.tracker_counts.active', 24)
            ->assertJsonPath('data.activity.statistics.entry_count', 12);
        $large = collect(DB::getQueryLog());
        DB::disableQueryLog();

        $activityReads = fn ($query) => str_contains($query['query'], 'habit_request_key');
        $this->assertCount(2, $small->filter($activityReads));
        $this->assertCount(2, $large->filter($activityReads));
        $this->assertSame($small->count(), $large->count());
        $this->assertLessThanOrEqual(32, $large->count());
    }
}
