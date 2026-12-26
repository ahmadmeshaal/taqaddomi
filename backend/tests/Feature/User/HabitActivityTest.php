<?php

namespace Tests\Feature\User;

use App\Jobs\PreparePersonalExport;
use App\Models\Account\DataExport;
use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Entry;
use App\Services\Account\UserProfiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class HabitActivityTest extends TestCase
{
    use RefreshDatabase;

    private function login(array $overrides = []): User
    {
        $this->guest();
        $csrf = $this->getJson('/api/v1/user/auth/csrf-token');
        $this->withUnencryptedCookies([config('session.cookie') => $csrf->getCookie(config('session.cookie'), false)->getValue()]);
        $user = User::factory()->create(array_replace(['date_of_birth' => '1990-01-01',
            'password' => 'Safe!Password123', 'email_verified_at' => null, 'account_visibility' => 'private'], $overrides));
        $login = $this->postJson('/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertOk();
        $this->withUnencryptedCookies([config('session.cookie') => $login->getCookie(config('session.cookie'), false)->getValue()]);

        return $user;
    }

    private function guest(): void
    {
        auth()->forgetGuards();
        $this->withCredentials()->withUnencryptedCookies([config('session.cookie') => 'guest'])
            ->withServerVariables(['REMOTE_ADDR' => '10.52.'.random_int(1, 254).'.'.random_int(1, 254)]);
    }

    private function habit(array $schedule, array $fields = []): string
    {
        $id = $this->postJson('/api/v1/user/trackers', $fields + [
            'title' => 'Reading', 'type' => 'habit', 'schedule' => $schedule,
        ])->assertCreated()->json('data.id');

        return '/api/v1/user/trackers/'.$id;
    }

    public function test_activity_retries_move_and_removal_preserve_server_eligibility(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-12T22:00:00Z'));
        $owner = $this->login(['date_of_birth' => '2010-01-01']);
        app(UserProfiles::class)->settings($owner)->update(['timezone' => 'Asia/Amman']);
        $path = $this->habit(['rule_type' => 'weekdays', 'weekdays' => [0]], ['start_date' => '2026-12-06']);
        $entries = $path.'/entries';
        $data = ['content' => 'Finished a chapter'];
        $first = ['Idempotency-Key' => 'habit-test-attempt-001'];
        $this->postJson($entries, $data)->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $id = $this->postJson($entries, $data, $first)->assertCreated()
            ->assertJsonPath('data.activity_date', '2026-12-13')->json('data.id');
        $this->postJson($entries, $data, $first)->assertCreated()->assertJsonPath('data.id', $id);
        $this->postJson($entries, ['content' => 'Different request'], $first)->assertConflict();
        $this->assertTrue(Entry::findOrFail($id)->streak_eligible);
        $this->getJson($entries.'?date=2026-12-13')->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson($entries.'/'.$id, ['activity_date' => '2026-12-12'])->assertOk();
        $this->patchJson($entries.'/'.$id, ['activity_date' => '2026-12-13', 'streak_eligible' => true])->assertOk();
        $this->assertFalse(Entry::findOrFail($id)->streak_eligible);
        $this->deleteJson($entries.'/'.$id)->assertNoContent();
        $this->postJson($entries, $data, $first)->assertConflict();
        $this->assertSoftDeleted('entries', ['id' => $id]);
    }

    public function test_public_history_and_media_are_scoped_and_privacy_revokes_access(): void
    {
        $owner = $this->login(['email_verified_at' => now(), 'account_visibility' => 'public']);
        Storage::fake('local');
        $path = $this->habit(['rule_type' => 'daily'], ['visibility' => 'public']);
        $entries = $path.'/entries';
        $public = $this->post($entries, ['visibility' => 'public', 'files' => [UploadedFile::fake()->image('habit.jpg')]],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'habit-media-attempt-001'])->assertCreated()->json('data');
        $private = $this->postJson($entries, ['content' => 'Private'], ['Idempotency-Key' => 'habit-media-attempt-002'])
            ->assertCreated()->json('data.id');
        $this->getJson($entries.'?audience=public')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $public['id']);
        $this->getJson($entries.'/'.$private.'?audience=public')->assertNotFound();
        $guestMedia = $public['attachments'][0]['url'].'?audience=public';
        $this->get($guestMedia)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->patchJson($entries.'/'.$public['id'], ['visibility' => 'private'])->assertOk();
        $this->getJson($guestMedia)->assertNotFound();

        $viewer = $this->login();
        $this->patchJson($entries.'/'.$public['id'], ['content' => 'Cannot edit'])->assertNotFound();
        DB::table('blocks')->insert(['blocker_id' => $owner->id, 'blocked_id' => $viewer->id,
            'created_at' => now(), 'updated_at' => now()]);
        $this->getJson($entries)->assertNotFound();
    }

    public function test_habit_export_contains_entries_media_and_rules_and_rejects_revoked_scope(): void
    {
        $owner = $this->login();
        Storage::fake('local');
        $path = $this->habit(['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 4]);
        $entry = $this->post($path.'/entries', ['content' => 'Read', 'files' => [UploadedFile::fake()->image('progress.jpg')]],
            ['Accept' => 'application/json', 'Idempotency-Key' => 'habit-export-attempt-001'])->assertCreated()->json('data');
        $export = DataExport::forceCreate(['user_id' => $owner->id, 'status' => 'pending',
            'auth_version' => $owner->fresh()->auth_version, 'selection' => json_encode(['tracking', 'media'])]);
        (new PreparePersonalExport($export->id))->handle();
        $export->refresh();
        $this->assertSame('completed', $export->status);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path($export->fileMedia->storage_path)));
        $data = json_decode($zip->getFromName('personal-data.json'), true);
        $this->assertSame($entry['id'], $data['entries'][0]['id']);
        $this->assertSame(4, (int) $data['habit_rules'][0]['target_count']);
        $this->assertNotFalse($zip->locateName('media/'.Entry::findOrFail($entry['id'])->attachments()->firstOrFail()->media_asset_id.'.webp'));
        $zip->close();
        ModerationAction::factory()->create(['target_type' => 'tracker', 'target_id' => (int) basename($path),
            'action_type' => 'restrict_distribution', 'starts_at' => now()->subMinute()]);
        $this->postJson('/api/v1/user/me/exports/'.$export->id.'/download', ['current_password' => 'Safe!Password123'])->assertGone();
    }
}
