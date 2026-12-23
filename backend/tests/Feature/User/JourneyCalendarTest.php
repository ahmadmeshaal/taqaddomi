<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Tracker;
use App\Services\Account\UserProfiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JourneyCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function login(array $attributes = []): User
    {
        $this->guest();
        $csrf = $this->getJson('/api/v1/user/auth/csrf-token');
        $this->withUnencryptedCookies([config('session.cookie') => $csrf->getCookie(config('session.cookie'), false)->getValue()]);
        $user = User::factory()->create(array_replace([
            'date_of_birth' => '1990-01-01', 'password' => 'Safe!Password123',
            'email_verified_at' => null, 'account_visibility' => 'private',
        ], $attributes));
        $login = $this->postJson('/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertOk();
        $this->withUnencryptedCookies([config('session.cookie') => $login->getCookie(config('session.cookie'), false)->getValue()]);

        return $user;
    }

    private function guest(): void
    {
        auth()->forgetGuards();
        $this->withCredentials()->withUnencryptedCookies([config('session.cookie') => 'guest'])
            ->withServerVariables(['REMOTE_ADDR' => '10.43.'.random_int(1, 254).'.'.random_int(1, 254)]);
    }

    private function path(User $owner, array $attributes = []): string
    {
        $tracker = Tracker::factory()->create(array_replace([
            'user_id' => $owner->id, 'type' => 'journey', 'visibility' => 'private',
            'status' => 'active', 'archived_at' => null,
            'start_date' => today()->subDays(14), 'timezone' => 'UTC',
        ], $attributes));

        return '/api/v1/user/trackers/'.$tracker->id;
    }

    public function test_local_boundaries_leap_day_counts(): void
    {
        $this->travelTo(CarbonImmutable::parse('2024-02-29T10:00:00Z'));
        $owner = $this->login();
        $path = $this->path($owner, ['start_date' => '2023-12-31', 'timezone' => 'Pacific/Kiritimati']);
        app(UserProfiles::class)->settings($owner)->update(['timezone' => 'America/Adak']);
        $this->postJson($path.'/entries', ['content' => 'First leap day entry', 'activity_date' => '2024-02-29', 'duration_minutes' => 20])->assertCreated();
        $this->postJson($path.'/entries', ['link' => 'https://example.org', 'activity_date' => '2024-02-29', 'duration_minutes' => 15])->assertCreated();
        $this->postJson($path.'/entries', ['content' => 'Today in Kiritimati'])->assertCreated()->assertJsonPath('data.activity_date', '2024-03-01');

        $this->getJson($path.'/calendar')->assertOk()
            ->assertJsonPath('data.month', '2024-03')->assertJsonPath('data.timezone', 'Pacific/Kiritimati')
            ->assertJsonPath('data.start_date', '2023-12-31')->assertJsonPath('data.local_today', '2024-03-01')
            ->assertJsonPath('data.days', [['date' => '2024-03-01', 'entry_count' => 1]])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($path.'/calendar?month=2024-02&page=2&per_page=1')->assertOk()
            ->assertJsonPath('data.days_in_month', 29)->assertJsonPath('data.first_weekday', 4)
            ->assertJsonPath('data.days', [['date' => '2024-02-29', 'entry_count' => 2]]);
        $this->getJson($path.'/entries?date=2024-02-29&per_page=1&page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2);
        $this->getJson($path.'/calendar?month=2023-12')->assertOk()->assertJsonCount(0, 'data.days');
        $this->getJson($path.'/calendar?month=2024-01')->assertOk()->assertJsonCount(0, 'data.days');
        foreach (['2023-11', '2024-04', '2024-2', '2024-13'] as $month) {
            $this->getJson($path.'/calendar?month='.$month)->assertUnprocessable()->assertJsonValidationErrors('month');
        }
        foreach (['2023-12-30', '2024-03-02'] as $date) {
            $this->postJson($path.'/entries', ['content' => 'Out of range', 'activity_date' => $date])->assertUnprocessable();
        }
    }

    public function test_day_one_move_across_months_and_removal(): void
    {
        $this->travelTo(CarbonImmutable::parse('2024-03-01T13:00:00Z'));
        $path = $this->path($this->login(), ['start_date' => '2024-02-29']);
        $id = $this->postJson($path.'/entries', ['content' => 'Moved', 'activity_date' => '2024-02-29'])
            ->assertCreated()->json('data.id');
        $this->getJson($path.'/calendar?month=2024-02')->assertJsonPath('data.days.0.date', '2024-02-29');
        $this->patchJson($path.'/entries/'.$id, ['activity_date' => '2024-03-01'])->assertOk();
        $this->getJson($path.'/calendar?month=2024-02')->assertJsonCount(0, 'data.days');
        $this->getJson($path.'/calendar')->assertJsonPath('data.days.0.date', '2024-03-01');
        $this->deleteJson($path.'/entries/'.$id)->assertNoContent();
        $this->getJson($path.'/calendar')->assertJsonCount(0, 'data.days');
        $this->guest();
        $this->getJson($path.'/calendar')->assertNotFound();
    }

    public function test_public_calendar_and_preview_exclude_private_days_and_counts(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15T13:00:00Z'));
        $owner = $this->login(['email_verified_at' => now(), 'account_visibility' => 'public']);
        $path = $this->path($owner, ['visibility' => 'shared', 'show_private_activity' => true]);
        $this->postJson($path.'/entries', ['content' => 'Private day', 'activity_date' => '2026-12-13', 'duration_minutes' => 70])
            ->assertCreated()->json('data.id');
        $shared = $this->postJson($path.'/entries', ['content' => 'Shared', 'visibility' => 'public', 'activity_date' => '2026-12-14', 'duration_minutes' => 5])
            ->assertCreated()->json('data.id');
        $this->postJson($path.'/entries', ['content' => 'Same day, private', 'activity_date' => '2026-12-14', 'duration_minutes' => 40])->assertCreated();

        $this->getJson($path.'/calendar')->assertJsonCount(2, 'data.days')->assertJsonPath('data.days.1.entry_count', 2);
        $this->getJson($path.'/calendar?audience=public')->assertJsonPath('data.days', [['date' => '2026-12-14', 'entry_count' => 1]]);
        $this->getJson($path.'/entries?audience=public')->assertJsonCount(1, 'data')->assertJsonPath('data.0.editable', false);
        $this->patchJson($path.'/entries/'.$shared, ['visibility' => 'private'])->assertOk();
        $this->getJson($path.'/calendar?audience=public')->assertJsonCount(0, 'data.days');
        $this->patchJson($path.'/entries/'.$shared, ['visibility' => 'public'])->assertOk();
        $this->guest();
        $this->getJson($path.'/calendar')->assertOk()->assertJsonPath('data.days', [['date' => '2026-12-14', 'entry_count' => 1]]);
        $viewer = $this->login();
        DB::table('blocks')->insert(['blocker_id' => $owner->id, 'blocked_id' => $viewer->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson($path.'/calendar')->assertNotFound();
        DB::table('blocks')->delete();
        $this->restrict('entry', $shared);
        $this->getJson($path.'/calendar')->assertOk()->assertJsonCount(0, 'data.days');
        $this->restrict('tracker', (int) basename($path));
        $this->getJson($path.'/calendar')->assertNotFound();
    }

    private function restrict(string $type, int $id): void
    {
        ModerationAction::factory()->create(['target_type' => $type, 'target_id' => $id,
            'action_type' => 'restrict_distribution', 'starts_at' => now()->subMinute()]);
    }
}
