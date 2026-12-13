<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Entry;
use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Tracker;
use App\Models\Tracking\TrackerStatusEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HabitCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function owner(string $timestamp): User
    {
        $this->travelTo(CarbonImmutable::parse($timestamp, 'UTC'));
        $this->withCredentials()->withServerVariables(['REMOTE_ADDR' => '10.58.'.random_int(1, 254).'.'.random_int(1, 254)]);
        $csrf = $this->getJson('/api/v1/user/auth/csrf-token');
        $this->withUnencryptedCookies([config('session.cookie') => $csrf->getCookie(config('session.cookie'), false)->getValue()]);
        $user = User::factory()->create([
            'date_of_birth' => '1990-01-01', 'password' => 'Safe!Password123', 'email_verified_at' => now(), 'account_visibility' => 'public',
        ]);
        $login = $this->postJson('/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertOk();
        $this->withUnencryptedCookies([config('session.cookie') => $login->getCookie(config('session.cookie'), false)->getValue()]);

        return $user;
    }

    private function habit(User $user, array $rules, array $attributes = []): Tracker
    {
        $tracker = Tracker::factory()->create($attributes + [
            'user_id' => $user->id, 'type' => 'habit', 'status' => 'active', 'visibility' => 'private',
            'start_date' => $rules[0]['effective_from'], 'timezone' => 'UTC', 'archived_at' => null,
        ]);
        foreach ($rules as $rule) {
            HabitRuleVersion::forceCreate(['tracker_id' => $tracker->id] + $rule);
        }

        return $tracker;
    }

    private function path(Tracker $tracker): string
    {
        return '/api/v1/user/trackers/'.$tracker->id;
    }

    private function attempt(Tracker $tracker, string $date, array $attributes = []): Entry
    {
        return Entry::factory()->create($attributes + [
            'tracker_id' => $tracker->id, 'activity_date' => $date, 'original_local_date' => $date,
            'activity_timezone' => $tracker->timezone, 'created_at' => $date.' 12:00:00',
        ]);
    }

    public function test_daily_calendar_uses_leap_day_and_edits_refresh_both_activity_and_scoring(): void
    {
        $user = $this->owner('2024-03-01 08:30:00');
        $tracker = $this->habit($user, [['rule_type' => 'daily', 'effective_from' => '2024-02-26']], ['timezone' => 'America/Adak']);
        $path = $this->path($tracker);
        $this->attempt($tracker, '2024-02-27', ['duration_minutes' => 5]);
        $this->getJson($path.'/calendar')->assertOk()
            ->assertJsonPath('data.local_today', '2024-02-29')->assertJsonPath('data.days_in_month', 29)
            ->assertJsonPath('data.days.24.state', 'before_start')->assertJsonPath('data.days.25.state', 'failed')
            ->assertJsonPath('data.days.26.state', 'completed')->assertJsonPath('data.days.28.state', 'in_progress');
        $this->getJson($path.'/calendar?month=2024-03')->assertUnprocessable();
        $first = $this->postJson($path.'/check-in', [], ['Idempotency-Key' => 'habit-calendar-check-01'])->assertCreated()->json('data.id');
        $second = $this->postJson($path.'/entries', ['content' => 'Timed activity', 'duration_minutes' => 20],
            ['Idempotency-Key' => 'habit-calendar-check-02'])->assertCreated()->json('data.id');
        $this->getJson($path.'/calendar')->assertOk()->assertJsonPath('data.days.28.state', 'completed')
            ->assertJsonPath('data.days.28.eligible_entry_count', 2)->assertJsonPath('data.statistics.activity_days', 2)
            ->assertJsonPath('data.statistics.duration_minutes', 25)
            ->assertJsonPath('data.statistics.series.0.completed_periods', 2)
            ->assertJsonPath('data.statistics.series.0.failed_periods', 2);
        $this->getJson($path.'/habit-progress')->assertOk()->assertJsonPath('data.streak.current', 1)
            ->assertJsonPath('data.streak.longest', 1)->assertJsonPath('data.statistics.entry_count', 3);
        $this->patchJson($path.'/entries/'.$second, ['activity_date' => '2024-02-28'])->assertOk()->assertJsonPath('data.backdated', true);
        $this->deleteJson($path.'/entries/'.$first)->assertNoContent();
        $this->getJson($path.'/entries?date=2024-02-28')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second);
        $this->getJson($path.'/calendar')->assertOk()->assertJsonPath('data.days.28.state', 'in_progress')
            ->assertJsonPath('data.days.27.state', 'failed')->assertJsonPath('data.days.27.entry_count', 1)
            ->assertJsonPath('data.days.27.eligible_entry_count', 0)->assertJsonPath('data.statistics.entry_count', 2);
        $this->getJson($path.'/habit-progress')->assertOk()->assertJsonPath('data.streak.current', 0)
            ->assertJsonPath('data.streak.longest', 1);
    }

    public function test_historical_weekday_schedule_and_lifecycle_distinguish_unscheduled_and_interrupted_days(): void
    {
        $user = $this->owner('2026-12-09 09:00:00');
        $tracker = $this->habit($user, [
            ['rule_type' => 'daily', 'effective_from' => '2026-10-01', 'effective_to' => '2026-12-06'],
            ['rule_type' => 'weekdays', 'weekdays' => [0, 2], 'effective_from' => '2026-12-06'],
        ]);
        foreach ([['2026-11-24 12:00', 'active', 'archived'], ['2026-12-05 18:00', 'archived', 'active']] as [$time, $old, $new]) {
            TrackerStatusEvent::forceCreate(['tracker_id' => $tracker->id, 'old_status' => $old, 'new_status' => $new,
                'occurred_at' => $time, 'effective_date' => substr($time, 0, 10)]);
        }
        $this->attempt($tracker, '2026-12-06');
        $this->attempt($tracker, '2026-12-07', ['streak_eligible' => false]);
        $path = $this->path($tracker);
        $this->getJson($path.'/calendar')->assertOk()->assertJsonPath('data.days.0.state', 'skipped')
            ->assertJsonPath('data.days.5.state', 'completed')->assertJsonPath('data.days.6.state', 'unscheduled')
            ->assertJsonPath('data.days.6.entry_count', 1)->assertJsonPath('data.days.6.eligible_entry_count', 0)
            ->assertJsonPath('data.days.7.state', 'failed')->assertJsonPath('data.days.10.state', 'future')
            ->assertJsonPath('data.statistics.series.0.unit', 'day')->assertJsonPath('data.statistics.series.0.failed_periods', 1);
        $this->postJson($path.'/complete')->assertOk();
        $this->getJson($path.'/habit-progress')->assertOk()->assertJsonPath('data.state', 'paused')->assertJsonPath('data.can_check_in', false);
        $this->getJson($path.'/calendar')->assertOk()->assertJsonPath('data.days.5.state', 'completed');
    }

    public function test_week_across_year_boundary_and_incoming_partial_month_use_full_targets_without_daily_failures(): void
    {
        $user = $this->owner('2027-02-03 16:00:00');
        $tracker = $this->habit($user, [
            ['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 2, 'effective_from' => '2026-12-30', 'effective_to' => '2027-01-03'],
            ['rule_type' => 'frequency', 'frequency_period' => 'month', 'target_count' => 2, 'effective_from' => '2027-01-03'],
        ]);
        $this->attempt($tracker, '2026-12-31');
        $this->attempt($tracker, '2027-01-01');
        $this->attempt($tracker, '2027-01-03');
        $path = $this->path($tracker);
        $december = $this->getJson($path.'/calendar?month=2026-12')->assertOk()
            ->assertJsonPath('data.days.29.state', 'frequency')->assertJsonPath('data.days.29.entry_count', 0)
            ->assertJsonPath('data.periods.0.start', '2026-12-27')->assertJsonPath('data.periods.0.end_exclusive', '2027-01-03')
            ->assertJsonPath('data.periods.0.partial', true)->assertJsonPath('data.periods.0.status', 'completed')
            ->assertJsonPath('data.periods.0.eligible_attempts', 2)->assertJsonCount(0, 'data.statistics.series');
        $this->getJson($path.'/calendar?month=2027-01')->assertOk()
            ->assertJsonPath('data.periods.0', $december->json('data.periods.0'))
            ->assertJsonPath('data.periods.1.unit', 'month')->assertJsonPath('data.periods.1.partial', true)
            ->assertJsonPath('data.periods.1.status', 'skipped')->assertJsonPath('data.periods.1.required_attempts', 2)
            ->assertJsonPath('data.days.20.state', 'frequency')->assertJsonPath('data.statistics.series.0.completed_periods', 1)
            ->assertJsonCount(1, 'data.statistics.series');
        $this->getJson($path.'/calendar')->assertOk()->assertJsonPath('data.periods.0.status', 'in_progress');
        $this->getJson($path.'/habit-progress')->assertOk()
            ->assertJsonPath('data.series.0.longest', 1)->assertJsonPath('data.streak.unit', 'month')
            ->assertJsonPath('data.streak.current', 0)->assertJsonPath('data.streak.longest', 0);
    }

    public function test_separate_day_series_in_one_month_are_not_combined_in_statistics(): void
    {
        $user = $this->owner('2026-12-15 18:00:00');
        $tracker = $this->habit($user, [
            ['rule_type' => 'daily', 'effective_from' => '2026-12-01', 'effective_to' => '2026-12-06'],
            ['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 2,
                'effective_from' => '2026-12-06', 'effective_to' => '2026-12-13'],
            ['rule_type' => 'daily', 'effective_from' => '2026-12-13'],
        ]);
        $this->attempt($tracker, '2026-12-05');
        $this->attempt($tracker, '2026-12-06');
        $this->attempt($tracker, '2026-12-06');
        $this->attempt($tracker, '2026-12-13');
        $this->getJson($this->path($tracker).'/calendar')->assertOk()->assertJsonPath('data.statistics.series', [
            ['unit' => 'day', 'starts_on' => '2026-12-01', 'ends_before' => '2026-12-06', 'completed_periods' => 1, 'failed_periods' => 4],
            ['unit' => 'week', 'starts_on' => '2026-12-06', 'ends_before' => '2026-12-13', 'completed_periods' => 1, 'failed_periods' => 0],
            ['unit' => 'day', 'starts_on' => '2026-12-13', 'ends_before' => '2027-01-01', 'completed_periods' => 1, 'failed_periods' => 1],
        ]);
    }

    public function test_public_calendar_response_is_identical_with_and_without_a_private_check_in(): void
    {
        $user = $this->owner('2026-12-09 18:00:00');
        $tracker = $this->habit($user, [['rule_type' => 'daily', 'effective_from' => '2026-12-01']], ['visibility' => 'shared']);
        $shared = $this->attempt($tracker, '2026-12-08', ['visibility' => 'shared']);
        $path = $this->path($tracker);
        $previous = $this->getJson($path.'/calendar?audience=public')->assertOk()->assertJsonMissingPath('data.statistics')
            ->assertJsonPath('data.days', [['date' => '2026-12-08', 'entry_count' => 1]]);
        $checkIn = $this->postJson($path.'/check-in', [], ['Idempotency-Key' => 'habit-private-calendar'])->assertCreated()->json('data.id');
        $this->getJson($path.'/calendar?audience=public')->assertOk()->assertExactJson($previous->json());
        Entry::findOrFail($checkIn)->forceFill(['visibility' => 'shared'])->save();
        $this->getJson($path.'/calendar?audience=public')->assertOk()->assertExactJson($previous->json());
        $this->getJson($path.'/entries/'.$checkIn.'?audience=public')->assertNotFound();
        $this->getJson($path.'/entries?date=2026-12-09&audience=public')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($path.'?audience=public')->assertOk()->assertJsonMissingPath('data.habit_progress');
        $this->getJson('/api/v1/user/profiles/'.$user->username.'/trackers')->assertOk()->assertJsonMissingPath('data.0.habit_progress');
        $this->getJson($path.'/calendar')->assertOk()->assertJsonPath('data.statistics.entry_count', 2);
        ModerationAction::factory()->create(['target_type' => 'entry', 'target_id' => $shared->id,
            'action_type' => 'restrict_distribution', 'starts_at' => now()]);
        $this->getJson($path.'/calendar?audience=public')->assertOk()->assertJsonCount(0, 'data.days');
        ModerationAction::factory()->create(['target_type' => 'tracker', 'target_id' => $tracker->id,
            'action_type' => 'restrict_distribution', 'starts_at' => now()]);
        $this->getJson($path.'/calendar')->assertNotFound();
        $this->getJson('/api/v1/user/trackers?type=habit')->assertOk()->assertJsonPath('data.0.habit_progress', null);
    }

    public function test_calendar_reads_only_the_enclosing_weeks_and_list_uses_one_batched_activity_read(): void
    {
        $user = $this->owner('2026-12-09 18:00:00');
        $rules = [['rule_type' => 'daily', 'effective_from' => '2024-01-01']];
        $tracker = $this->habit($user, $rules);
        $this->attempt($tracker, '2024-01-09');
        $this->attempt($tracker, '2026-12-09');
        DB::enableQueryLog();
        $this->getJson($this->path($tracker).'/calendar')->assertOk()->assertJsonPath('data.statistics.entry_count', 1);
        $activityReads = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'habit_request_key'))->values();
        DB::disableQueryLog();
        $this->assertCount(1, $activityReads);
        $this->assertContains('2026-11-29', $activityReads[0]['bindings']);
        $this->assertContains('2026-12-10', $activityReads[0]['bindings']);

        $this->habit($user, $rules);
        $this->habit($user, $rules);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $list = $this->getJson('/api/v1/user/trackers?type=habit&sort=oldest')->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.habit_progress.streak.current', 1);
        $activityReads = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'habit_request_key'));
        DB::disableQueryLog();
        $this->assertCount(1, $activityReads);
        $this->assertSame($list->json('data.0.habit_progress.streak'), $this->getJson($this->path($tracker).'/habit-progress')->assertOk()->json('data.streak'));

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/v1/user/trackers?type=habit&include_habit_progress=0')->assertOk()->assertJsonPath('data.0.habit_progress', null);
        $activityReads = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'habit_request_key'));
        DB::disableQueryLog();
        $this->assertCount(0, $activityReads);
    }
}
