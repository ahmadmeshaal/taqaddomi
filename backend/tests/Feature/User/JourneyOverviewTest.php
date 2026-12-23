<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Tracking\Tracker;
use App\Services\Account\UserProfiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JourneyOverviewTest extends TestCase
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

    public function test_account_logging_week_and_today_follow_timezone_and_changes(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-12T23:30:00Z'));
        $owner = $this->login();
        app(UserProfiles::class)->settings($owner)->update(['timezone' => 'Asia/Amman']);
        $path = $this->path($owner);
        $entry = $this->postJson($path.'/entries', ['content' => 'Backdated', 'activity_date' => '2026-12-10'])->assertCreated()->json('data.id');
        $this->getJson('/api/v1/user/dashboard/week')->assertOk()->assertJsonPath('data.today', '2026-12-13')
            ->assertJsonPath('data.days.0', ['date' => '2026-12-13', 'count' => 1])->assertJsonCount(7, 'data.days');
        $this->getJson('/api/v1/user/dashboard/focus')->assertOk()->assertJsonPath('data.rows.0.logged_today', 1)
            ->assertJsonPath('data.rows.0.journey.local_today', '2026-12-12');
        $this->deleteJson($path.'/entries/'.$entry)->assertNoContent();
        $this->getJson('/api/v1/user/dashboard/week')->assertJsonPath('data.days.0.count', 0);
        $this->getJson('/api/v1/user/dashboard/focus')->assertJsonPath('data.rows.0.logged_today', 0);
        $this->guest();
        $this->getJson('/api/v1/user/dashboard/focus')->assertUnauthorized();
    }

    public function test_profile_counts_and_dashboard_isolation(): void
    {
        $owner = $this->login(['email_verified_at' => now(), 'account_visibility' => 'public']);
        $path = $this->path($owner, ['visibility' => 'shared']);
        $public = '/api/v1/user/profiles/'.$owner->username.'/progress';
        $this->postJson($path.'/entries', ['content' => 'Private'])->assertCreated();
        $this->postJson($path.'/entries', ['content' => 'Shared', 'visibility' => 'public'])->assertCreated();
        $archived = $this->path($owner, ['visibility' => 'shared']);
        $this->postJson($archived.'/entries', ['content' => 'Archived', 'visibility' => 'public'])->assertCreated();
        $this->postJson($archived.'/archive')->assertOk();
        $this->getJson('/api/v1/user/me/progress')->assertJsonPath('data.entries', 3)->assertJsonPath('data.active', 1);
        $this->getJson($public)->assertOk()->assertJsonPath('data.journeys', 1)->assertJsonPath('data.entries', 1)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/v1/user/dashboard/focus')->assertJsonCount(1, 'data.rows');
        $viewer = $this->login();
        $this->getJson('/api/v1/user/dashboard/focus?user_id='.$owner->id)->assertJsonCount(0, 'data.rows');
        $this->getJson('/api/v1/user/me/progress')->assertJsonPath('data.entries', 0);
        $this->getJson($public)->assertOk()->assertJsonPath('data.entries', 1);
        DB::table('blocks')->insert(['blocker_id' => $owner->id, 'blocked_id' => $viewer->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson($public)->assertNotFound();
    }
}
