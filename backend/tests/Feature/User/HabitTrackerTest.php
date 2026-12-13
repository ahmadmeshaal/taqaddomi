<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Category;
use App\Models\Tracking\Entry;
use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Tag;
use App\Models\Tracking\Tracker;
use App\Services\Account\UserProfiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HabitTrackerTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/user/trackers';

    private function login(array $attributes = []): User
    {
        $this->guest();
        $csrf = $this->getJson('/api/v1/user/auth/csrf-token');
        $this->withUnencryptedCookies([config('session.cookie') => $csrf->getCookie(config('session.cookie'), false)->getValue()]);
        $user = User::factory()->create(array_replace([
            'date_of_birth' => '1990-01-01', 'password' => 'Safe!Password123',
            'email_verified_at' => null, 'account_visibility' => 'private',
        ], $attributes));
        $session = $this->postJson('/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertOk();
        $this->withUnencryptedCookies([config('session.cookie') => $session->getCookie(config('session.cookie'), false)->getValue()]);

        return $user;
    }

    private function guest(): void
    {
        auth()->forgetGuards();
        $this->withCredentials()->withUnencryptedCookies([config('session.cookie') => 'guest'])
            ->withServerVariables(['REMOTE_ADDR' => '10.51.'.random_int(1, 254).'.'.random_int(1, 254)]);
    }

    private function createHabit(array $schedule, array $attributes = []): string
    {
        $id = $this->postJson(self::API, array_replace([
            'type' => 'habit', 'title' => 'Practice', 'schedule' => $schedule,
        ], $attributes))->assertCreated()->assertJsonPath('data.type', 'habit')
            ->assertJsonPath('data.entry_count', null)->json('data.id');

        return self::API.'/'.$id;
    }

    public function test_all_four_schedules_taxonomy_and_mixed_list_filters(): void
    {
        $this->login();
        $category = Category::factory()->create(['is_active' => true]);
        $tag = Tag::factory()->create(['is_active' => true]);
        foreach ([
            ['rule_type' => 'daily'],
            ['rule_type' => 'weekdays', 'weekdays' => [6, 0, 3]],
            ['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 9],
            ['rule_type' => 'frequency', 'frequency_period' => 'month', 'target_count' => 32],
        ] as $schedule) {
            $path = $this->createHabit($schedule, ['category_id' => $category->id, 'tag_ids' => [$tag->id]]);
            $result = $this->getJson($path)->assertOk()
                ->assertJsonPath('data.schedule.rule_type', $schedule['rule_type'])
                ->assertJsonPath('data.category.id', $category->id)->assertJsonPath('data.tags.0.id', $tag->id);
            if (isset($schedule['target_count'])) {
                $result->assertJsonPath('data.schedule.target_count', $schedule['target_count'])
                    ->assertJsonPath('data.schedule.frequency_period', $schedule['frequency_period']);
            }
            if (isset($schedule['weekdays'])) {
                $result->assertJsonPath('data.schedule.weekdays', [0, 3, 6]);
            }
        }
        $this->postJson(self::API, ['title' => 'Original Journey'])->assertCreated()->assertJsonPath('data.type', 'journey');
        $this->getJson(self::API)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::API.'?type=all')->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('counts.all', 5);
        $this->getJson(self::API.'?type=habit&category_id='.$category->id.'&q=Practice&per_page=2')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 4);
    }

    public function test_wrong_fields_empty_weekdays_and_invalid_frequency_are_rejected(): void
    {
        $this->login();
        $base = ['title' => 'Invalid', 'type' => 'habit'];
        $this->postJson(self::API, $base)->assertUnprocessable()->assertJsonValidationErrors('schedule');
        foreach ([
            [['rule_type' => 'daily', 'target_count' => null], 'schedule.target_count'],
            [['rule_type' => 'weekdays', 'weekdays' => []], 'schedule.weekdays'],
            [['rule_type' => 'weekdays', 'weekdays' => [7, 7]], 'schedule.weekdays.0'],
            [['rule_type' => 'frequency', 'frequency_period' => 'day', 'target_count' => 1], 'schedule.frequency_period'],
            [['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 0], 'schedule.target_count'],
            [['rule_type' => 'frequency', 'frequency_period' => 'month', 'target_count' => 65536], 'schedule.target_count'],
        ] as [$value, $field]) {
            $this->postJson(self::API, $base + ['schedule' => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->postJson(self::API, $base + ['schedule' => ['rule_type' => 'daily'], 'target_date' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('target_date');
        $this->postJson(self::API, ['type' => 'journey', 'title' => 'Wrong schedule', 'schedule' => ['rule_type' => 'daily']])
            ->assertUnprocessable()->assertJsonValidationErrors('schedule');
        $this->assertDatabaseCount('habit_rule_versions', 0);
    }

    public function test_weekly_schedule_changes_preserve_the_current_period_and_existing_entries(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-12T22:00:00Z'));
        $owner = $this->login();
        app(UserProfiles::class)->settings($owner)->update(['timezone' => 'Asia/Amman']);
        $path = $this->createHabit(['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 3]);
        $trackerId = (int) basename($path);
        $entry = Entry::factory()->create(['tracker_id' => $trackerId]);
        app(UserProfiles::class)->settings($owner)->update(['timezone' => 'America/Adak']);

        $this->patchJson($path, ['schedule' => ['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 4]])
            ->assertOk()->assertJsonPath('data.timezone', 'Asia/Amman')
            ->assertJsonPath('data.start_date', '2026-12-13')
            ->assertJsonPath('data.schedule.target_count', 3)->assertJsonPath('data.schedule.effective_to', '2026-12-20')
            ->assertJsonPath('data.pending_schedule.effective_from', '2026-12-20')->assertJsonPath('data.pending_schedule.target_count', 4);
        $this->patchJson($path, ['schedule' => ['rule_type' => 'weekdays', 'weekdays' => [2, 0]]])
            ->assertOk()->assertJsonPath('data.pending_schedule.effective_from', '2026-12-20')
            ->assertJsonPath('data.pending_schedule.weekdays', [0, 2]);
        $this->patchJson($path, ['type' => 'journey'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->getJson($path.'/calendar')->assertOk()->assertJsonPath('data.type', 'habit');
        $this->postJson($path.'/entries', ['content' => 'Missing request key'])->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->assertDatabaseCount('habit_rule_versions', 2);
        $this->assertDatabaseHas('entries', ['id' => $entry->id, 'tracker_id' => $trackerId]);
        $this->assertSame('frequency', HabitRuleVersion::where('tracker_id', $trackerId)->effectiveOn('2026-12-19')->firstOrFail()->rule_type);
        $this->assertSame('weekdays', HabitRuleVersion::where('tracker_id', $trackerId)->effectiveOn('2026-12-20')->firstOrFail()->rule_type);
    }

    public function test_monthly_boundary_and_rollover_use_the_fixed_timezone(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-01T04:00:00Z'));
        $owner = $this->login();
        app(UserProfiles::class)->settings($owner)->update(['timezone' => 'America/Adak']);
        $path = $this->createHabit(['rule_type' => 'frequency', 'frequency_period' => 'month', 'target_count' => 8]);
        $this->patchJson($path, ['schedule' => ['rule_type' => 'daily']])
            ->assertOk()->assertJsonPath('data.local_today', '2026-12-31')
            ->assertJsonPath('data.schedule.frequency_period', 'month')
            ->assertJsonPath('data.pending_schedule.effective_from', '2027-01-01');
        $this->travelTo(CarbonImmutable::parse('2027-01-01T12:00:00Z'));
        $this->getJson($path)->assertOk()->assertJsonPath('data.schedule.rule_type', 'daily')
            ->assertJsonPath('data.pending_schedule', null);
        $this->patchJson($path, ['schedule' => ['rule_type' => 'weekdays', 'weekdays' => [0]]])
            ->assertOk()->assertJsonPath('data.pending_schedule.effective_from', '2027-01-02');
    }

    public function test_private_minor_habits_and_public_disclosure_gates(): void
    {
        $minor = $this->login(['date_of_birth' => today()->subYears(15)]);
        $private = $this->createHabit(['rule_type' => 'daily']);
        $this->patchJson($private, ['visibility' => 'public'])->assertUnprocessable();
        $this->getJson($private)->assertOk()->assertJsonPath('data.schedule.rule_type', 'daily');
        $owner = $this->login(['email_verified_at' => now(), 'account_visibility' => 'public']);
        $path = $this->createHabit(['rule_type' => 'daily'], ['visibility' => 'public']);
        $this->patchJson($path, ['schedule' => ['rule_type' => 'weekdays', 'weekdays' => [0, 1]]])->assertOk();
        Entry::factory()->create(['tracker_id' => (int) basename($path), 'visibility' => 'private']);
        $this->guest();
        $this->getJson($private)->assertNotFound();
        $this->getJson($path)->assertOk()->assertJsonPath('data.schedule.rule_type', 'daily')
            ->assertJsonMissingPath('data.pending_schedule')->assertJsonMissingPath('data.timezone')
            ->assertJsonPath('data.entry_count', null);
        $profile = '/api/v1/user/profiles/'.$owner->username.'/trackers?type=habit';
        $this->getJson($profile)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.entry_count', null);
        $viewer = $this->login();
        $this->patchJson($path, ['title' => 'Cannot modify'])->assertNotFound();
        DB::table('blocks')->insert(['blocker_id' => $owner->id, 'blocked_id' => $viewer->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson($path)->assertNotFound();
        $this->getJson($profile)->assertNotFound();
        $this->guest();
        ModerationAction::factory()->create(['target_type' => 'tracker', 'target_id' => (int) basename($path),
            'action_type' => 'restrict_distribution', 'starts_at' => now()->subMinute()]);
        $this->getJson($path)->assertNotFound();
        $this->getJson($profile)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_habit_lifecycle_preserves_rules_and_archive_does_not_republish(): void
    {
        $this->login(['email_verified_at' => now(), 'account_visibility' => 'public']);
        $path = $this->createHabit(['rule_type' => 'daily'], ['visibility' => 'public']);
        $entry = Entry::factory()->create(['tracker_id' => (int) basename($path), 'visibility' => 'shared']);
        $this->postJson($path.'/complete')->assertOk()->assertJsonPath('data.status', 'completed');
        $this->patchJson($path, ['schedule' => ['rule_type' => 'weekdays', 'weekdays' => [2]]])->assertConflict();
        $this->postJson($path.'/archive')->assertOk()->assertJsonPath('data.archived', true);
        $this->postJson($path.'/restore')->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.visibility', 'private');
        $this->getJson($path.'?audience=public')->assertNotFound();
        $this->postJson($path.'/reopen')->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.schedule.rule_type', 'daily');
        $this->assertSame('private', $entry->fresh()->visibility);
        $this->assertDatabaseCount('habit_rule_versions', 1);
        $tracker = Tracker::findOrFail((int) basename($path));
        $this->assertSame(5, $tracker->statusEvents()->count());
        $tracker->forceFill(['visibility' => 'members_only'])->save();
        $this->getJson($path)->assertOk()->assertJsonPath('data.schedule.rule_type', 'daily');
        $this->getJson($path.'?audience=public')->assertNotFound();
        ModerationAction::factory()->create(['target_type' => 'tracker', 'target_id' => $tracker->id,
            'action_type' => 'restrict_distribution', 'starts_at' => now()->subMinute()]);
        $this->patchJson($path, ['schedule' => ['rule_type' => 'weekdays', 'weekdays' => [2]]])->assertNotFound();
        $this->assertDatabaseCount('habit_rule_versions', 1);
    }
}
