<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Commerce\Subscription;
use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Category;
use App\Models\Tracking\Entry;
use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Tracker;
use App\Models\Tracking\TrackerStatusEvent;
use App\Services\Account\UserProfiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PersonalAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/user/analytics';

    private function login(string $now = '2026-12-14 12:00:00', string $timezone = 'UTC'): User
    {
        $this->travelTo(CarbonImmutable::parse($now, 'UTC'));
        $this->withCredentials()->withServerVariables(['REMOTE_ADDR' => '10.66.'.random_int(1, 254).'.'.random_int(1, 254)]);
        $csrf = $this->getJson('/api/v1/user/auth/csrf-token')->assertOk();
        $this->withUnencryptedCookies([config('session.cookie') => $csrf->getCookie(config('session.cookie'), false)->getValue()]);
        $owner = User::factory()->create(['password' => 'Safe!Password123', 'date_of_birth' => '1990-01-01',
            'email_verified_at' => null, 'created_at' => '2020-01-01 00:00:00']);
        app(UserProfiles::class)->settings($owner)->update(['timezone' => $timezone]);
        $response = $this->postJson('/api/v1/user/auth/login', ['identity' => $owner->email, 'password' => 'Safe!Password123'])->assertOk();
        $this->withUnencryptedCookies([config('session.cookie') => $response->getCookie(config('session.cookie'), false)->getValue()]);

        return $owner;
    }

    private function tracker(User $owner, array $attributes = [], ?array $rule = null): Tracker
    {
        $tracker = Tracker::factory()->create($attributes + ['user_id' => $owner->id, 'type' => $rule ? 'habit' : 'journey',
            'start_date' => '2026-01-01', 'timezone' => 'UTC', 'visibility' => 'private']);
        if ($rule) {
            HabitRuleVersion::forceCreate(['tracker_id' => $tracker->id] + $rule + ['effective_from' => $tracker->start_date->toDateString()]);
        }

        return $tracker;
    }

    private function entry(Tracker $tracker, string $utc, array $attributes = []): Entry
    {
        $date = CarbonImmutable::parse($utc, 'UTC')->setTimezone($tracker->timezone)->toDateString();

        return Entry::factory()->create($attributes + ['tracker_id' => $tracker->id, 'created_at' => $utc,
            'activity_date' => $date, 'original_local_date' => $date, 'activity_timezone' => $tracker->timezone,
            'streak_eligible' => true, 'duration_minutes' => null, 'visibility' => 'private']);
    }

    public function test_admin_authentication_does_not_grant_personal_analytics_access(): void
    {
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin')->getJson(self::URL)->assertUnauthorized();
    }

    public function test_guest_is_denied_and_free_unverified_and_premium_users_get_the_same_basic_analytics(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $owner = $this->login();
        $free = $this->getJson(self::URL)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.period', ['from' => '2026-11-15', 'to' => '2026-12-14', 'days' => 30])
            ->assertJsonPath('data.previous_period', ['from' => '2026-10-16', 'to' => '2026-11-14', 'days' => 30])
            ->assertJsonPath('data.statistics', ['entry_count' => 0, 'activity_days' => 0, 'duration_minutes' => 0, 'eligible_attempts' => 0])
            ->assertJsonPath('data.changes.entry_count.state', 'no_activity')->assertJsonPath('data.changes.entry_count.percentage', null)
            ->assertJsonCount(30, 'data.timeline')->json('data');
        Subscription::factory()->create(['user_id' => $owner->id, 'status' => 'active']);
        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => $free]);
    }

    public function test_presets_and_custom_ranges_are_inclusive_and_previous_windows_never_overlap(): void
    {
        $this->login();
        foreach ([7 => '2026-12-08', 30 => '2026-11-15', 90 => '2026-09-16'] as $length => $from) {
            $response = $this->getJson(self::URL.'?range='.$length)->assertOk()->assertJsonPath('data.period.from', $from)
                ->assertJsonPath('data.period.days', $length)->assertJsonCount($length, 'data.timeline');
            $this->assertSame(CarbonImmutable::parse($from)->subDay()->toDateString(), $response->json('data.previous_period.to'));
        }
        $this->getJson(self::URL.'?range=custom&from=2026-01-01&to=2026-03-31')->assertOk()
            ->assertJsonPath('data.period.days', 90)->assertJsonPath('data.previous_period.to', '2025-12-31');
    }

    public function test_invalid_dates_ranges_units_and_filters_are_rejected(): void
    {
        $this->login();
        foreach (['range=0', 'range=365', 'range=custom', 'range=custom&from=2026-12-15&to=2026-12-15',
            'range=custom&from=2026-01-01&to=2026-04-01', 'range=custom&from=2026-12-10&to=2026-12-09',
            'range=custom&from=2026-02-30&to=2026-03-01', 'from=2026-12-01', 'interval=year', 'tracker_page=0',
            'tracker_id[]=1', 'type=community', 'range=custom&from=1800-01-01&to=1800-01-02'] as $query) {
            $this->getJson(self::URL.'?'.$query)->assertUnprocessable();
        }
    }

    public function test_logging_totals_duration_distinct_days_and_zero_baselines_use_real_records(): void
    {
        $owner = $this->login();
        $a = $this->tracker($owner);
        $b = $this->tracker($owner, ['status' => 'completed', 'archived_at' => now(), 'completed_at' => now()]);
        $this->entry($a, '2026-12-08 00:00:00', ['duration_minutes' => 10]);
        $this->entry($a, '2026-12-08 01:00:00', ['duration_minutes' => 20, 'activity_date' => '2026-11-01', 'streak_eligible' => false]);
        $this->entry($b, '2026-12-08 02:00:00', ['duration_minutes' => 5]);
        $this->entry($a, '2026-12-14 12:00:01'); // Future timestamp cannot count.
        $this->entry($a, '2026-12-01 00:00:00');
        $this->entry($a, '2026-12-07 23:59:59');
        $this->getJson(self::URL.'?range=7')->assertOk()
            ->assertJsonPath('data.statistics.entry_count', 3)->assertJsonPath('data.statistics.activity_days', 1)
            ->assertJsonPath('data.statistics.duration_minutes', 35)->assertJsonPath('data.previous_statistics.entry_count', 2)
            ->assertJsonPath('data.changes.entry_count.percentage', 50)->assertJsonPath('data.changes.activity_days.percentage', -50)
            ->assertJsonPath('data.changes.duration_minutes.state', 'new_activity')->assertJsonPath('data.changes.duration_minutes.percentage', null)
            ->assertJsonPath('data.categories.0.statistics.activity_days', 1);
        $this->getJson(self::URL.'?range=custom&from=2026-12-09&to=2026-12-09')->assertOk()
            ->assertJsonPath('data.changes.entry_count.percentage', -100);
    }

    public function test_timezone_midnights_and_dst_use_local_calendar_days_not_utc_or_fixed_offsets(): void
    {
        $owner = $this->login('2026-03-10 15:00:00', 'America/New_York');
        $tracker = $this->tracker($owner, ['timezone' => 'Asia/Amman']);
        $this->entry($tracker, '2026-03-08 04:59:59'); // March 7 in New York.
        $this->entry($tracker, '2026-03-08 05:00:00'); // March 8 midnight, before DST.
        $this->entry($tracker, '2026-03-09 03:59:59'); // Still March 8.
        $this->entry($tracker, '2026-03-09 04:00:00'); // March 9 midnight, after DST.
        $this->getJson(self::URL.'?range=custom&from=2026-03-08&to=2026-03-09')->assertOk()
            ->assertJsonPath('data.statistics.entry_count', 3)->assertJsonPath('data.statistics.activity_days', 2)
            ->assertJsonPath('data.previous_statistics.entry_count', 1)->assertJsonPath('data.timeline.0.entry_count', 2)
            ->assertJsonPath('data.timeline.1.entry_count', 1)->assertJsonPath('data.period.days', 2);
    }

    public function test_leap_days_year_boundaries_and_monday_chart_buckets(): void
    {
        $owner = $this->login('2026-12-14 12:00:00');
        $tracker = $this->tracker($owner, ['start_date' => '2024-01-01']);
        $this->entry($tracker, '2024-02-29 12:00:00');
        $this->entry($tracker, '2025-12-31 12:00:00');
        $this->getJson(self::URL.'?range=custom&from=2024-02-28&to=2024-03-01')->assertOk()
            ->assertJsonPath('data.period.days', 3)->assertJsonPath('data.timeline.1.entry_count', 1);
        $this->getJson(self::URL.'?range=custom&from=2025-12-31&to=2026-01-02&interval=month')->assertOk()
            ->assertJsonCount(2, 'data.timeline')->assertJsonPath('data.timeline.0.to', '2025-12-31');
        $this->getJson(self::URL.'?range=custom&from=2026-12-05&to=2026-12-09&interval=week')->assertOk()
            ->assertJsonPath('data.timeline.0.to', '2026-12-06')->assertJsonPath('data.timeline.1.from', '2026-12-07');
    }

    public function test_habit_attempts_are_scored_and_period_units_are_never_combined(): void
    {
        $owner = $this->login('2026-12-15 12:00:00');
        $daily = $this->tracker($owner, ['start_date' => '2026-12-01'], ['rule_type' => 'daily']);
        $weekly = $this->tracker($owner, ['start_date' => '2026-12-01'], ['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 2]);
        $this->entry($daily, '2026-12-08 10:00:00');
        $this->entry($daily, '2026-12-08 11:00:00');
        $this->entry($daily, '2026-12-09 11:00:00', ['activity_date' => '2026-12-07', 'streak_eligible' => false]);
        $this->entry($weekly, '2026-12-08 10:00:00', ['is_habit_check_in' => true]);
        $this->entry($weekly, '2026-12-08 11:00:00', ['is_habit_check_in' => true]);
        $this->getJson(self::URL.'?range=custom&from=2026-12-07&to=2026-12-13')->assertOk()
            ->assertJsonPath('data.statistics.entry_count', 5)->assertJsonPath('data.statistics.eligible_attempts', 4)
            ->assertJsonPath('data.habit_periods.day.completed', 1)->assertJsonPath('data.habit_periods.day.failed', 6)
            ->assertJsonPath('data.habit_periods.week.completed', 1)->assertJsonPath('data.habit_periods.week.failed', 0)
            ->assertJsonPath('data.habit_periods.month.completed', 0);
    }

    public function test_partial_unscheduled_unresolved_interrupted_and_changed_rules_retain_the_existing_engine_policy(): void
    {
        $owner = $this->login('2026-12-15 12:00:00');
        $partial = $this->tracker($owner, ['start_date' => '2026-12-03'], ['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 3]);
        $this->entry($partial, '2026-12-03 12:00:00'); // Not enough for a partial period.
        $paused = $this->tracker($owner, ['start_date' => '2026-12-01'], ['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 2]);
        TrackerStatusEvent::forceCreate(['tracker_id' => $paused->id, 'old_status' => 'active', 'new_status' => 'archived',
            'effective_date' => '2026-12-08', 'occurred_at' => '2026-12-08 09:00:00']);
        TrackerStatusEvent::forceCreate(['tracker_id' => $paused->id, 'old_status' => 'archived', 'new_status' => 'active',
            'effective_date' => '2026-12-09', 'occurred_at' => '2026-12-09 09:00:00']);
        $this->entry($paused, '2026-12-10 12:00:00'); // Inside interrupted period, cannot score.
        $changed = $this->tracker($owner, ['start_date' => '2026-12-01'], ['rule_type' => 'weekdays', 'weekdays' => [1], 'effective_to' => '2026-12-08']);
        HabitRuleVersion::forceCreate(['tracker_id' => $changed->id, 'rule_type' => 'frequency', 'frequency_period' => 'month',
            'target_count' => 2, 'effective_from' => '2026-12-08']);
        $this->entry($changed, '2026-12-07 10:00:00');
        $this->entry($changed, '2026-12-08 10:00:00'); // Monthly period unresolved and cannot be a daily completion.
        $response = $this->getJson(self::URL.'?range=custom&from=2026-12-01&to=2026-12-14')->assertOk()
            ->assertJsonPath('data.habit_periods.day.completed', 1)->assertJsonPath('data.habit_periods.day.failed', 0)
            ->assertJsonPath('data.habit_periods.week.failed', 1)->assertJsonPath('data.habit_periods.month.failed', 0)
            ->assertJsonPath('data.statistics.eligible_attempts', 3);
        $this->assertArrayNotHasKey('adherence', $response->json('data'));
    }

    public function test_foreign_and_restricted_trackers_and_removed_entries_do_not_leak_into_any_projection(): void
    {
        $owner = $this->login();
        $visible = $this->tracker($owner, ['title' => 'Visible']);
        $restricted = $this->tracker($owner, ['title' => 'Hidden tracker']);
        $foreign = $this->tracker(User::factory()->create(), ['visibility' => 'shared', 'title' => 'Foreign']);
        $this->entry($visible, '2026-12-10 12:00:00');
        $this->entry($visible, '2026-12-10 13:00:00')->delete();
        $hidden = $this->entry($visible, '2026-12-10 14:00:00');
        $this->entry($restricted, '2026-12-10 12:00:00');
        $this->entry($foreign, '2026-12-10 12:00:00');
        foreach ([['tracker', $restricted->id], ['entry', $hidden->id]] as [$type, $id]) {
            ModerationAction::factory()->create(['target_type' => $type, 'target_id' => $id, 'action_type' => 'restrict_distribution', 'starts_at' => now()]);
        }
        $this->getJson(self::URL.'?user_id='.$foreign->user_id)->assertOk()->assertJsonPath('data.statistics.entry_count', 1)
            ->assertJsonCount(1, 'data.trackers.data')->assertJsonMissing(['title' => 'Hidden tracker'])->assertJsonMissing(['title' => 'Foreign'])
            ->assertJsonMissingPath('data.user_id')->assertJsonMissingPath('data.email');
        $this->getJson(self::URL.'?tracker_id='.$foreign->id)->assertNotFound();
        $this->getJson(self::URL.'?tracker_id='.$restricted->id)->assertNotFound();
        ModerationAction::factory()->create(['target_type' => 'user', 'target_id' => $owner->id, 'action_type' => 'suspend_account', 'starts_at' => now()]);
        $this->assertContains($this->getJson(self::URL)->status(), [401, 403]);
    }

    public function test_monthly_partial_targets_and_tracker_timezones_keep_historical_periods_distinct(): void
    {
        $owner = $this->login('2026-12-15 12:00:00', 'America/Los_Angeles');
        $complete = $this->tracker($owner, ['start_date' => '2026-11-15', 'timezone' => 'Asia/Amman'],
            ['rule_type' => 'frequency', 'frequency_period' => 'month', 'target_count' => 2]);
        $skip = $this->tracker($owner, ['start_date' => '2026-11-15', 'timezone' => 'Asia/Amman'],
            ['rule_type' => 'frequency', 'frequency_period' => 'month', 'target_count' => 2]);
        $this->entry($complete, '2026-11-15 21:00:00');
        $this->entry($complete, '2026-11-16 21:00:00');
        $this->entry($skip, '2026-11-15 21:00:00');
        $this->getJson(self::URL.'?range=custom&from=2026-11-01&to=2026-11-30')->assertOk()
            ->assertJsonPath('data.statistics.eligible_attempts', 3)
            ->assertJsonPath('data.habit_periods.month.completed', 1)->assertJsonPath('data.habit_periods.month.failed', 0)
            ->assertJsonPath('data.habit_periods.day.completed', 0)->assertJsonPath('data.habit_periods.week.completed', 0);
    }

    public function test_tracker_type_filters_breakdowns_pagination_and_query_count_stay_batched(): void
    {
        $owner = $this->login();
        $category = Category::factory()->create();
        $first = $this->tracker($owner, ['category_id' => $category->id]);
        $habit = $this->tracker($owner, [], ['rule_type' => 'daily']);
        $this->entry($first, '2026-12-10 12:00:00');
        $this->entry($habit, '2026-12-10 12:00:00');
        DB::enableQueryLog();
        $this->getJson(self::URL.'?range=7')->assertOk();
        $small = DB::getQueryLog();
        DB::disableQueryLog();
        for ($i = 0; $i < 22; $i++) {
            $tracker = $this->tracker($owner, ['category_id' => $category->id], ['rule_type' => 'daily']);
            $this->entry($tracker, '2026-12-10 12:00:00');
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(self::URL.'?range=7&tracker_page=2')->assertOk()->assertJsonCount(12, 'data.trackers.data')
            ->assertJsonPath('data.trackers.total', 24)->assertJsonPath('data.trackers.last_page', 2)
            ->assertJsonPath('data.statistics.entry_count', 24);
        $large = DB::getQueryLog();
        DB::disableQueryLog();
        // MariaDB may perform one connection/schema discovery read on the first request.
        $this->assertLessThanOrEqual(count($small), count($large));
        $this->assertLessThanOrEqual(30, count($large));
        foreach ([$small, $large] as $queries) {
            $this->assertCount(1, array_filter($queries, fn ($query) => str_contains($query['query'], 'AS logged_date')));
            $this->assertCount(2, array_filter($queries, fn ($query) => str_contains($query['query'], 'habit_request_key')));
        }
        $aggregate = collect($large)->first(fn ($query) => str_contains($query['query'], 'AS logged_date'));
        $driver = DB::connection()->getDriverName();
        $plan = DB::select(($driver === 'sqlite' ? 'EXPLAIN QUERY PLAN ' : 'EXPLAIN ').$aggregate['query'], $aggregate['bindings']);
        file_put_contents(storage_path('framework/testing/analytics-query-'.$driver.'.json'), json_encode([
            'small_queries' => count($small), 'large_queries' => count($large), 'sql' => $aggregate['query'], 'plan' => $plan,
        ], JSON_PRETTY_PRINT));
        $this->getJson(self::URL.'?type=journey')->assertOk()->assertJsonPath('data.statistics.entry_count', 1);
        $this->getJson(self::URL.'?tracker_id='.$first->id)->assertOk()->assertJsonPath('data.trackers.total', 1)
            ->assertJsonPath('data.categories.0.statistics.entry_count', 1);
    }
}
