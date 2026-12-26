<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Entry;
use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Tracker;
use App\Models\Tracking\TrackerStatusEvent;
use App\Services\Tracking\HabitProgress;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HabitProgressTest extends TestCase
{
    use RefreshDatabase;

    private function owner(string $now): User
    {
        $this->travelTo(CarbonImmutable::parse($now, 'UTC'));
        $this->withCredentials()->withServerVariables(['REMOTE_ADDR' => '10.53.'.random_int(1, 254).'.'.random_int(1, 254)]);
        $csrf = $this->getJson('/api/v1/user/auth/csrf-token');
        $this->withUnencryptedCookies([config('session.cookie') => $csrf->getCookie(config('session.cookie'), false)->getValue()]);
        $owner = User::factory()->create(['date_of_birth' => '1990-01-01', 'password' => 'Safe!Password123']);
        $login = $this->postJson('/api/v1/user/auth/login', ['identity' => $owner->email, 'password' => 'Safe!Password123'])->assertOk();
        $this->withUnencryptedCookies([config('session.cookie') => $login->getCookie(config('session.cookie'), false)->getValue()]);

        return $owner;
    }

    private function tracker(User $user, array $rules, string $tz = 'UTC'): Tracker
    {
        $tracker = Tracker::factory()->create([
            'user_id' => $user->id, 'type' => 'habit', 'status' => 'active', 'visibility' => 'private',
            'start_date' => $rules[0]['effective_from'], 'timezone' => $tz, 'archived_at' => null,
        ]);
        foreach ($rules as $rule) {
            HabitRuleVersion::forceCreate(['tracker_id' => $tracker->id] + $rule);
        }

        return $tracker;
    }

    private function entry(Tracker $tracker, string $timestamp, ?string $effective = null): Entry
    {
        $created = CarbonImmutable::parse($timestamp, 'UTC');
        $day = $created->setTimezone($tracker->timezone)->toDateString();

        return Entry::factory()->create([
            'tracker_id' => $tracker->id, 'created_at' => $created, 'activity_date' => $effective ?? $day,
            'original_local_date' => $day, 'streak_eligible' => $effective === null || $effective === $day,
            'activity_timezone' => $tracker->timezone,
        ]);
    }

    private function path(Tracker $tracker): string
    {
        return '/api/v1/user/trackers/'.$tracker->id;
    }

    public function test_daily_quick_check_ins_use_one_day_and_recalculate_after_removal(): void
    {
        $owner = $this->owner('2026-12-16 15:00:00');
        $tracker = $this->tracker($owner, [['rule_type' => 'daily', 'effective_from' => '2026-12-13']]);
        $this->entry($tracker, '2026-12-13 10:00:00');
        $this->entry($tracker, '2026-12-14 10:00:00');
        $path = $this->path($tracker);
        $first = ['Idempotency-Key' => 'habit-quick-checkin-01'];
        $second = ['Idempotency-Key' => 'habit-quick-checkin-02'];
        $this->getJson($path.'/habit-progress')->assertOk()->assertJsonPath('data.period.status', 'in_progress')
            ->assertJsonPath('data.streak.current', 0)->assertJsonPath('data.streak.longest', 2);
        $one = $this->postJson($path.'/check-in', [], $first)->assertCreated()->assertJsonPath('data.check_in', true)
            ->assertJsonPath('data.content', null)->assertJsonPath('data.visibility', 'private')->json('data.id');
        $this->postJson($path.'/check-in', [], $first)->assertCreated()->assertJsonPath('data.id', $one);
        $two = $this->postJson($path.'/check-in', [], $second)->assertCreated()->json('data.id');
        $this->patchJson($path.'/entries/'.$two, ['visibility' => 'public'])->assertUnprocessable();
        $this->getJson($path.'/habit-progress')->assertOk()->assertJsonPath('data.period.status', 'completed')
            ->assertJsonPath('data.period.eligible_attempts', 2)->assertJsonPath('data.streak.unit', 'day')
            ->assertJsonPath('data.streak.current', 1)->assertJsonPath('data.streak.longest', 2);
        $this->deleteJson($path.'/entries/'.$one)->assertNoContent();
        $this->deleteJson($path.'/entries/'.$two)->assertNoContent();
        $this->getJson($path.'/habit-progress')->assertOk()->assertJsonPath('data.period.status', 'in_progress')
            ->assertJsonPath('data.streak.current', 0)->assertJsonPath('data.streak.longest', 2);
        $this->getJson($path.'/habit-progress?audience=public')->assertNotFound();
    }

    public function test_daily_and_weekday_rule_versions_share_one_day_series(): void
    {
        $owner = $this->owner('2026-12-16 12:00:00');
        $tracker = $this->tracker($owner, [
            ['rule_type' => 'daily', 'effective_from' => '2026-12-13', 'effective_to' => '2026-12-15'],
            ['rule_type' => 'weekdays', 'weekdays' => [2, 4], 'effective_from' => '2026-12-15'],
        ]);
        foreach (['13', '14', '15'] as $day) {
            $this->entry($tracker, "2026-12-$day 09:00:00");
        }
        $path = $this->path($tracker);
        $this->postJson($path.'/check-in', [], ['Idempotency-Key' => 'unscheduled-habit-01'])->assertCreated();
        $this->getJson($path.'/habit-progress')->assertOk()->assertJsonPath('data.period.status', 'unscheduled')
            ->assertJsonPath('data.period.entries', 1)->assertJsonPath('data.period.eligible_attempts', 0)
            ->assertJsonPath('data.streak.current', 3)->assertJsonCount(1, 'data.series');
    }

    public function test_partial_week_skips_unmet_target_and_weekly_target_edits_preserve_unit(): void
    {
        $owner = $this->owner('2026-12-27 13:00:00');
        $tracker = $this->tracker($owner, [
            ['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 3,
                'effective_from' => '2026-12-08', 'effective_to' => '2026-12-20'],
            ['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 2, 'effective_from' => '2026-12-20'],
        ]);
        foreach (['08', '08', '13', '13', '13', '20', '20'] as $day) {
            $this->entry($tracker, "2026-12-$day 10:00:00");
        }
        $path = $this->path($tracker);
        $this->getJson($path.'/habit-progress')->assertOk()->assertJsonPath('data.period.start', '2026-12-27')
            ->assertJsonPath('data.period.end_exclusive', '2027-01-03')->assertJsonPath('data.period.status', 'in_progress')
            ->assertJsonPath('data.streak.current', 2)->assertJsonCount(1, 'data.series');
        $this->entry($tracker, '2026-12-08 15:00:00');
        $this->getJson($path.'/habit-progress')->assertOk()->assertJsonPath('data.streak.current', 3);
    }

    public function test_incoming_partial_month_and_leap_day_start_a_separate_measurement_series(): void
    {
        $owner = $this->owner('2024-02-29 22:30:00Z');
        $tracker = $this->tracker($owner, [
            ['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 2,
                'effective_from' => '2024-02-18', 'effective_to' => '2024-02-25'],
            ['rule_type' => 'frequency', 'frequency_period' => 'month', 'target_count' => 2, 'effective_from' => '2024-02-25'],
        ], 'America/Adak');
        $this->entry($tracker, '2024-02-18 16:00:00');
        $this->entry($tracker, '2024-02-18 17:00:00');
        $this->entry($tracker, '2024-02-29 16:00:00');
        $this->entry($tracker, '2024-02-29 17:00:00');
        $this->getJson($this->path($tracker).'/habit-progress')->assertOk()
            ->assertJsonPath('data.local_today', '2024-02-29')
            ->assertJsonPath('data.period.effective_start', '2024-02-25')->assertJsonPath('data.period.end_exclusive', '2024-03-01')
            ->assertJsonPath('data.period.partial', true)->assertJsonPath('data.period.status', 'completed')
            ->assertJsonPath('data.series.0.unit', 'week')->assertJsonPath('data.series.0.longest', 1)
            ->assertJsonPath('data.streak.unit', 'month')->assertJsonPath('data.streak.current', 1);
    }

    public static function scheduleTransitions(): iterable
    {
        $rules = [
            'daily' => ['day', ['rule_type' => 'daily']],
            'weekdays' => ['day', ['rule_type' => 'weekdays', 'weekdays' => [0, 6]]],
            'weekly' => ['week', ['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 1]],
            'monthly' => ['month', ['rule_type' => 'frequency', 'frequency_period' => 'month', 'target_count' => 1]],
        ];
        foreach ($rules as $outgoing => [$fromUnit, $from]) {
            foreach ($rules as $incoming => [$toUnit, $to]) {
                yield "$outgoing to $incoming" => [$fromUnit, $from, $toUnit, $to];
            }
        }
    }

    #[DataProvider('scheduleTransitions')]
    public function test_schedule_transitions_keep_runs_only_within_the_same_unit(string $fromUnit, array $from, string $toUnit, array $to): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-02-01 12:00:00', 'UTC'));
        $start = match ($fromUnit) {
            'day' => '2026-01-31',
            'week' => '2026-01-25',
            'month' => '2026-01-01',
        };
        if ($from['rule_type'] === 'weekdays') {
            $from['weekdays'] = [6];
        }
        if ($to['rule_type'] === 'weekdays') {
            $to['weekdays'] = [0];
        }
        if (isset($to['target_count'])) {
            $to['target_count'] = 2;
        }
        $tracker = $this->tracker(User::factory()->create(), [
            $from + ['effective_from' => $start, 'effective_to' => '2026-02-01'],
            $to + ['effective_from' => '2026-02-01'],
        ]);
        $this->entry($tracker, '2026-01-31 09:00:00');
        $this->entry($tracker, '2026-02-01 09:00:00');
        $this->entry($tracker, '2026-02-01 10:00:00');

        $summary = app(HabitProgress::class)->summary($tracker);
        $same = $fromUnit === $toUnit;
        $this->assertCount($same ? 1 : 2, $summary['series']);
        $this->assertSame($same ? 2 : 1, $summary['series'][0]['longest']);
        $this->assertSame($toUnit, $summary['streak']['unit']);
        $this->assertSame($same ? 2 : 1, $summary['streak']['current']);
        $this->assertSame($to['target_count'] ?? 1, $summary['period']['required_attempts']);
    }

    public static function interruptedSchedules(): array
    {
        return [
            'daily' => [
                ['rule_type' => 'daily'], '2026-12-13', ['2026-12-13 08:00', '2026-12-15 08:00', '2026-12-16 10:00'],
                '2026-12-15 12:00', '2026-12-16 08:00', '2026-12-17 09:00', 1, 1,
            ],
            'weekdays' => [
                ['rule_type' => 'weekdays', 'weekdays' => [0, 2, 3, 4]], '2026-12-13',
                ['2026-12-13 08:00', '2026-12-15 08:00', '2026-12-16 10:00'],
                '2026-12-15 12:00', '2026-12-16 08:00', '2026-12-17 09:00', 2, 2,
            ],
            'weekly' => [
                ['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 2], '2026-12-06',
                ['2026-12-06 08:00', '2026-12-06 09:00', '2026-12-19 10:00', '2026-12-20 10:00', '2026-12-20 11:00'],
                '2026-12-15 12:00', '2026-12-20 08:00', '2026-12-27 09:00', 1, 1,
            ],
            'monthly' => [
                ['rule_type' => 'frequency', 'frequency_period' => 'month', 'target_count' => 2], '2026-10-01',
                ['2026-10-01 08:00', '2026-10-01 09:00', '2027-01-02 10:00', '2027-01-02 11:00'],
                '2026-12-15 12:00', '2027-01-01 08:00', '2027-01-04 09:00', 0, 1,
            ],
        ];
    }

    #[DataProvider('interruptedSchedules')]
    public function test_interrupted_periods_only_score_targets_met_before_interruption(
        array $rule,
        string $start,
        array $timestamps,
        string $pausedAt,
        string $resumedAt,
        string $now,
        int $current,
        int $longest,
    ): void {
        $owner = $this->owner($now);
        $tracker = $this->tracker($owner, [$rule + ['effective_from' => $start]]);
        foreach ($timestamps as $timestamp) {
            $this->entry($tracker, $timestamp);
        }
        foreach ([[$pausedAt, 'active', 'archived'], [$resumedAt, 'archived', 'active']] as [$time, $old, $new]) {
            TrackerStatusEvent::forceCreate(['tracker_id' => $tracker->id, 'old_status' => $old, 'new_status' => $new,
                'occurred_at' => $time, 'effective_date' => substr($time, 0, 10)]);
        }
        $this->getJson($this->path($tracker).'/habit-progress')->assertOk()
            ->assertJsonPath('data.streak.current', $current)->assertJsonPath('data.streak.longest', $longest);
    }

    public function test_quick_check_in_requires_a_habit_and_cannot_bypass_journey_content_rules(): void
    {
        $owner = $this->owner('2026-12-13 12:00:00');
        $habit = $this->tracker($owner, [['rule_type' => 'daily', 'effective_from' => '2026-12-13']]);
        $journey = Tracker::factory()->create(['user_id' => $owner->id, 'type' => 'journey', 'status' => 'active',
            'start_date' => '2026-12-13', 'timezone' => 'UTC', 'archived_at' => null]);
        $key = ['Idempotency-Key' => 'habit-quick-kind-001'];
        $this->postJson($this->path($journey).'/check-in', [], $key)->assertNotFound();
        $this->postJson($this->path($journey).'/entries', [])->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->postJson($this->path($habit).'/entries', [], $key)->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->postJson($this->path($habit).'/check-in', ['visibility' => 'public'], $key)->assertUnprocessable();
        $this->postJson($this->path($habit).'/check-in', ['activity_date' => '2026-12-14'], $key)
            ->assertUnprocessable()->assertJsonValidationErrors('activity_date');
    }

    public function test_same_second_completion_and_restriction_pause_without_reviving_private_access(): void
    {
        $owner = $this->owner('2026-12-13 12:00:00');
        $tracker = $this->tracker($owner, [['rule_type' => 'daily', 'effective_from' => '2026-12-13']]);
        $path = $this->path($tracker);
        $this->getJson($path)->assertOk()->assertJsonPath('data.can_check_in', true);
        $this->getJson('/api/v1/user/trackers?type=habit')->assertOk()->assertJsonPath('data.0.can_check_in', true);
        $this->postJson($path.'/check-in', [], ['Idempotency-Key' => 'habit-same-second-001'])->assertCreated();
        $this->postJson($path.'/complete')->assertOk();
        $this->getJson($path.'/habit-progress')->assertOk()->assertJsonPath('data.state', 'paused')
            ->assertJsonPath('data.period.status', 'completed')->assertJsonPath('data.streak.current', 1)
            ->assertJsonPath('data.can_check_in', false);
        $this->postJson($path.'/check-in', [], ['Idempotency-Key' => 'habit-same-second-002'])->assertConflict();
        $this->postJson($path.'/reopen')->assertOk();
        $restriction = ModerationAction::factory()->create(['target_type' => 'tracker', 'target_id' => $tracker->id,
            'action_type' => 'restrict_distribution', 'starts_at' => now()]);
        $this->getJson($path.'/habit-progress')->assertOk()->assertJsonPath('data.state', 'paused')
            ->assertJsonPath('data.period', null)->assertJsonPath('data.streak', null);
        $this->getJson($path)->assertOk()->assertJsonPath('data.can_check_in', false);
        $this->getJson('/api/v1/user/trackers?type=habit')->assertOk()->assertJsonPath('data.0.can_check_in', false);
        $this->postJson($path.'/check-in', [], ['Idempotency-Key' => 'habit-same-second-003'])->assertNotFound();
        $restriction->forceFill(['status' => 'revoked', 'revoked_at' => now()->addSecond()])->save();
        $this->travel(2)->seconds();
        $this->getJson($path.'/habit-progress')->assertOk()->assertJsonPath('data.streak.current', 1);
    }
}
