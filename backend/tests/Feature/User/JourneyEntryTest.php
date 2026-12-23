<?php

namespace Tests\Feature\User;

use App\Jobs\PreparePersonalExport;
use App\Models\Account\DataExport;
use App\Models\Account\User;
use App\Models\Media\MediaAsset;
use App\Models\Moderation\ModerationAction;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Services\Account\PersonalExportScope;
use App\Services\Admin\ReportTargetLocks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class JourneyEntryTest extends TestCase
{
    use RefreshDatabase;

    private function login(array $attributes = []): User
    {
        auth()->forgetGuards();
        $this->withCredentials()->withServerVariables(['REMOTE_ADDR' => '10.21.'.random_int(1, 254).'.'.random_int(1, 254)]);
        $csrf = $this->getJson('/api/v1/user/auth/csrf-token');
        $this->withUnencryptedCookies([config('session.cookie') => $csrf->getCookie(config('session.cookie'), false)->getValue()]);
        $user = User::factory()->create(array_replace([
            'date_of_birth' => '1990-01-01', 'password' => 'Safe!Password123',
            'email_verified_at' => null, 'account_visibility' => 'private',
        ], $attributes));
        $result = $this->postJson('/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertOk();
        $this->withUnencryptedCookies([config('session.cookie') => $result->getCookie(config('session.cookie'), false)->getValue()]);

        return $user;
    }

    private function journey(User $owner, array $attributes = []): string
    {
        $tracker = Tracker::factory()->create(array_replace([
            'user_id' => $owner->id, 'type' => 'journey', 'visibility' => 'private',
            'status' => 'active', 'archived_at' => null, 'start_date' => today()->subDays(4),
            'timezone' => 'Asia/Amman',
        ], $attributes));

        return '/api/v1/user/trackers/'.$tracker->id.'/entries';
    }

    private function upload(string $path, array $fields)
    {
        return $this->post($path, $fields, ['Accept' => 'application/json']);
    }

    public function test_cards_only_summarize_visible_activity_and_never_expose_hidden_dates(): void
    {
        $owner = $this->login(['email_verified_at' => now(), 'account_visibility' => 'public']);
        $path = $this->journey($owner, ['visibility' => 'shared']);
        $list = '/api/v1/user/trackers';
        $public = '/api/v1/user/profiles/'.$owner->username.'/trackers';
        $this->getJson($list)->assertOk()->assertJsonPath('data.0.entry_count', 0)
            ->assertJsonPath('data.0.last_activity_date', null)->assertJsonPath('data.0.can_add_entry', true);
        $today = today('Asia/Amman');
        $earlier = $today->copy()->subDays(2)->toDateString();
        $this->postJson($path, ['content' => 'Private'])->assertCreated();
        $shared = $this->postJson($path, ['content' => 'Shared', 'activity_date' => $earlier, 'visibility' => 'public'])
            ->assertCreated()->json('data.id');
        $later = $this->postJson($path, ['content' => 'Restricted', 'visibility' => 'public'])->assertCreated()->json('data.id');
        ModerationAction::factory()->create(['target_type' => 'entry', 'target_id' => $later,
            'action_type' => 'restrict_distribution', 'starts_at' => now()->subMinute()]);
        $removed = $this->postJson($path, ['content' => 'Removed', 'visibility' => 'public'])->assertCreated()->json('data.id');
        $this->deleteJson($path.'/'.$removed)->assertNoContent();
        $this->getJson($list)->assertOk()->assertJsonPath('data.0.entry_count', 2)
            ->assertJsonPath('data.0.last_activity_date', $today->toDateString())->assertJsonPath('data.0.can_share_entries', true);
        $this->getJson($public)->assertOk()->assertJsonPath('data.0.entry_count', 1);
        $this->withUnencryptedCookies([config('session.cookie') => 'guest']);
        auth()->forgetGuards();
        $this->getJson($public)->assertOk()->assertJsonPath('data.0.entry_count', 1);
        $viewer = $this->login();
        $this->getJson($public)->assertOk()->assertJsonPath('data.0.entry_count', 1)
            ->assertJsonPath('data.0.last_activity_date', $earlier)->assertJsonPath('data.0.can_add_entry', false);
        Entry::findOrFail($shared)->update(['visibility' => 'private']);
        $this->getJson($public)->assertOk()->assertJsonPath('data.0.entry_count', 0)
            ->assertJsonPath('data.0.last_activity_date', null);
        DB::table('blocks')->insert(['blocker_id' => $owner->id, 'blocked_id' => $viewer->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson($public)->assertNotFound();
    }

    public function test_card_query_count_is_constant_and_non_writable_journeys_have_no_action(): void
    {
        $owner = $this->login(['email_verified_at' => now(), 'account_visibility' => 'public']);
        $list = '/api/v1/user/trackers';
        $path = $this->journey($owner, ['visibility' => 'shared']);
        $this->postJson($path, ['content' => 'Private'])->assertCreated();
        $this->getJson($list)->assertOk();
        $queries = function () use ($list) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson($list)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $single = $queries();
        for ($i = 0; $i < 4; $i++) {
            $this->journey($owner, ['visibility' => 'shared']);
        }
        $this->assertSame($single, $queries());

        $id = Tracker::where('user_id', $owner->id)->oldest('id')->value('id');
        ModerationAction::factory()->create(['target_type' => 'tracker', 'target_id' => $id,
            'action_type' => 'restrict_distribution', 'starts_at' => now()->subMinute()]);
        $this->getJson($list.'?sort=oldest')->assertOk()->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.entry_count', null)->assertJsonPath('data.0.last_activity_date', null)
            ->assertJsonPath('data.0.can_add_entry', false)->assertJsonPath('data.0.can_share_entries', false);
        $this->journey($owner, ['status' => 'completed', 'completed_at' => now()]);
        $this->journey($owner, ['archived_at' => now()]);
        foreach (['archived', 'completed'] as $status) {
            $this->getJson($list.'?status='.$status)->assertOk()->assertJsonPath('data.0.can_add_entry', false);
        }
    }

    public function test_text_and_link_entries_allow_same_day_use_tracker_timezone_and_keep_backdating_ineligible(): void
    {
        $owner = $this->login();
        $this->travelTo(now()->setDate(2026, 12, 12)->setTime(23, 30));
        $path = $this->journey($owner, ['start_date' => '2026-12-10']);
        $first = $this->postJson($path, ['content' => 'Today'])->assertCreated()
            ->assertJsonPath('data.activity_date', '2026-12-13')->assertJsonPath('data.activity_timezone', 'Asia/Amman')->json('data.id');
        $this->postJson($path, ['content' => 'Same day'])->assertCreated();
        $link = $this->postJson($path, ['activity_date' => '2026-12-11', 'link' => 'https://example.org/notes'])
            ->assertCreated()->assertJsonPath('data.attachments.0.type', 'link')->json('data.id');
        $this->assertSame('2026-12-13', Entry::findOrFail($link)->original_local_date->toDateString());
        $this->assertTrue(Entry::findOrFail($first)->streak_eligible);
        $this->getJson($path.'?date=2026-12-13&per_page=1')->assertOk()->assertJsonPath('entry_count', 3)->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');
        $this->patchJson($path.'/'.$link, ['activity_date' => '2026-12-13'])->assertOk();
        $this->assertFalse(Entry::findOrFail($link)->streak_eligible);
        $this->patchJson($path.'/'.$first, ['activity_date' => '2026-12-11'])->assertOk();
        $this->patchJson($path.'/'.$first, ['activity_date' => '2026-12-13'])->assertOk();
        $this->assertFalse(Entry::findOrFail($first)->streak_eligible);
        foreach (['2026-12-09', '2026-12-14'] as $date) {
            $this->postJson($path, ['content' => 'Invalid date', 'activity_date' => $date])->assertUnprocessable()->assertJsonValidationErrors('activity_date');
        }
        $this->postJson($path, ['link' => 'javascript:alert(1)'])->assertUnprocessable();
        $this->postJson($path, ['title' => 'Title alone'])->assertUnprocessable();
    }

    public function test_multipart_image_replace_and_remove_protect_paths_and_old_assets(): void
    {
        $owner = $this->login();
        Storage::fake('local');
        $path = $this->journey($owner);
        $entry = $this->upload($path, ['files' => [UploadedFile::fake()->image('private.png')]])->assertCreated()->json('data');
        $old = MediaAsset::firstOrFail();
        $url = $entry['attachments'][0]['url'];
        $this->assertSame('image/webp', $entry['attachments'][0]['mime_type']);
        $this->assertArrayNotHasKey('storage_path', $entry['attachments'][0]);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->upload($path.'/'.$entry['id'], ['_method' => 'PATCH', 'remove_attachments' => [$entry['attachments'][0]['id']],
            'files' => [UploadedFile::fake()->image('replacement.png')]])->assertOk()->assertJsonCount(1, 'data.attachments');
        $this->getJson($url)->assertNotFound();
        Storage::disk('local')->assertMissing($old->storage_path);
        $this->assertDatabaseMissing('media_assets', ['id' => $old->id]);
        $this->deleteJson($path.'/'.$entry['id'])->assertNoContent();
        $this->getJson($path.'/'.$entry['id'])->assertNotFound();
        $this->assertSoftDeleted('entries', ['id' => $entry['id']]);
    }

    public function test_replacement_keeps_media_referenced_by_an_unpublished_linked_post(): void
    {
        $owner = $this->login();
        Storage::fake('local');
        $path = $this->journey($owner);
        $entry = $this->upload($path, ['content' => 'Keep the entry', 'files' => [UploadedFile::fake()->image('preserve.jpg')]])
            ->assertCreated()->json('data');
        $old = MediaAsset::firstOrFail();
        $post = Post::factory()->create(['entry_id' => $entry['id'], 'user_id' => $owner->id, 'status' => 'unpublished']);
        DB::table('post_media')->insert(['post_id' => $post->id, 'media_asset_id' => $old->id]);
        $this->patchJson($path.'/'.$entry['id'], ['remove_attachments' => [$entry['attachments'][0]['id']]])->assertOk();
        Storage::disk('local')->assertExists($old->storage_path);
        $this->getJson($entry['attachments'][0]['url'])->assertNotFound();
        $this->deleteJson($path.'/'.$entry['id'])->assertNoContent();
        $this->assertDatabaseHas('posts', ['id' => $post->id, 'entry_id' => $entry['id']]);
        $this->assertTrue(DB::transaction(fn () => app(ReportTargetLocks::class)
            ->lock('entry', $entry['id'])->trashed()));
    }

    public function test_video_containers_have_a_playable_stream_and_serve_ranges(): void
    {
        $owner = $this->login();
        Storage::fake('local');
        $path = $this->journey($owner);
        foreach (['mp4', 'webm'] as $format) {
            $filename = 'journey-progress.'.$format;
            $file = new UploadedFile(base_path('tests/Fixtures/'.$filename), $filename, 'application/octet-stream', null, true);
            $item = $this->upload($path, ['files' => [$file]])->assertCreated()
                ->assertJsonPath('data.attachments.0.type', 'video')->json('data.attachments.0');
            $this->get($item['url'], ['Range' => 'bytes=0-31'])->assertStatus(206)
                ->assertHeader('Content-Type', 'video/'.$format)->assertHeader('Accept-Ranges', 'bytes');
        }
    }

    public function test_bad_files_and_forged_attachment_ids_do_not_create_assets_or_entries(): void
    {
        $owner = $this->login();
        Storage::fake('local');
        $path = $this->journey($owner);
        $this->upload($path, ['files' => [UploadedFile::fake()->createWithContent('malformed.mp4', 'not video')]])->assertUnprocessable();
        $this->upload($path, ['files' => [UploadedFile::fake()->image('oversize.png')->size(10241)]])->assertUnprocessable();
        $asset = MediaAsset::factory()->create();
        $this->postJson($path, ['content' => 'Forged', 'media_asset_id' => $asset->id])->assertUnprocessable();
        $this->postJson($path, ['content' => 'Forged', 'remove_attachments' => [200]])->assertNotFound();
        $this->assertDatabaseCount('entries', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_storage_is_rolled_back_when_a_later_attachment_write_fails(): void
    {
        $owner = $this->login();
        Storage::fake('local');
        $path = $this->journey($owner);
        $writes = 0;
        MediaAsset::creating(function () use (&$writes) {
            if (++$writes === 2) {
                throw new RuntimeException('synthetic attachment failure');
            }
        });
        $this->upload($path, ['files' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]])->assertServerError();
        $this->assertDatabaseCount('entries', 0);
        $this->assertDatabaseCount('media_assets', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_public_access_revokes_media_on_privacy_moderation_blocking_and_archive(): void
    {
        $owner = $this->login(['email_verified_at' => now(), 'account_visibility' => 'public']);
        Storage::fake('local');
        $path = $this->journey($owner, ['visibility' => 'shared']);
        $private = $this->postJson($path, ['content' => 'Private content'])->assertCreated()->json('data.id');
        $entry = $this->upload($path, ['visibility' => 'public', 'files' => [UploadedFile::fake()->image('example.jpg')]])->assertCreated()->json('data');
        $url = $entry['attachments'][0]['url'];
        $guest = ['REMOTE_ADDR' => '10.64.10.59'];
        $this->assertSame(2, $this->getJson($path)->assertOk()->json('entry_count'));
        $this->withUnencryptedCookies([config('session.cookie') => 'guest'])->withServerVariables($guest);
        auth()->forgetGuards();
        $this->getJson($path)->assertOk()->assertJsonPath('entry_count', 1);
        $this->getJson($path.'/'.$private)->assertNotFound();
        $this->get($url)->assertOk();
        $entryModel = Entry::findOrFail($entry['id']);
        $entryModel->update(['visibility' => 'private']);
        $this->get($url)->assertNotFound();
        $entryModel->update(['visibility' => 'shared']);
        $restriction = ModerationAction::factory()->create(['target_type' => 'entry', 'target_id' => $entryModel->id, 'action_type' => 'restrict_distribution', 'starts_at' => now()->subMinute()]);
        $this->get($url)->assertNotFound();
        $restriction->forceFill(['revoked_at' => now()])->save();
        $viewer = $this->login(['email_verified_at' => now()]);
        $this->patchJson($path.'/'.$entryModel->id, ['content' => 'Other account'])->assertNotFound();
        DB::table('blocks')->insert(['blocker_id' => $owner->id, 'blocked_id' => $viewer->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->get($url)->assertNotFound();
        DB::table('blocks')->delete();
        $entryModel->tracker->forceFill(['visibility' => 'members_only'])->save();
        $this->get($url)->assertNotFound();
        $entryModel->tracker->forceFill(['visibility' => 'shared', 'archived_at' => now()])->save();
        $this->get($url)->assertNotFound();
    }

    public function test_unverified_and_minor_private_access_lifecycle_and_existing_post_handling(): void
    {
        $owner = $this->login(['date_of_birth' => today()->subYears(15)]);
        $path = $this->journey($owner, ['visibility' => 'shared']);
        $this->postJson($path, ['content' => 'Cannot share', 'visibility' => 'public'])->assertUnprocessable();
        $entry = Entry::findOrFail($this->postJson($path, ['content' => 'Private is permitted'])->assertCreated()->json('data.id'));
        $post = Post::factory()->create(['entry_id' => $entry->id, 'user_id' => $owner->id, 'status' => 'published']);
        $this->patchJson($path.'/'.$entry->id, ['content' => 'Edited', 'visibility' => 'private'])->assertOk();
        $this->assertSame('unpublished', $post->fresh()->status);
        $entry->tracker->forceFill(['status' => 'completed'])->save();
        $this->getJson($path.'/'.$entry->id)->assertOk()->assertJsonPath('data.editable', false);
        $this->postJson($path, ['content' => 'Cannot log'])->assertConflict();
        $this->deleteJson($path.'/'.$entry->id)->assertConflict();
        $entry->tracker->forceFill(['status' => 'active', 'archived_at' => now()])->save();
        $this->patchJson($path.'/'.$entry->id, ['content' => 'Cannot edit'])->assertConflict();
        $owner->forceFill(['deletion_requested_at' => now()])->save();
        $this->getJson($path)->assertNotFound();
    }

    public function test_export_includes_new_entries_and_eligible_media_and_rejects_stale_download(): void
    {
        $owner = $this->login();
        Storage::fake('local');
        $path = $this->journey($owner);
        $entry = $this->upload($path, ['content' => 'Export this progress', 'files' => [UploadedFile::fake()->image('export.jpg')]])->assertCreated()->json('data');
        $export = DataExport::forceCreate(['user_id' => $owner->id, 'status' => 'pending',
            'auth_version' => $owner->fresh()->auth_version, 'selection' => json_encode(['tracking', 'media'])]);
        (new PreparePersonalExport($export->id))->handle();
        $export->refresh();
        $this->assertSame('completed', $export->status);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path($export->fileMedia->storage_path)));
        $data = json_decode($zip->getFromName('personal-data.json'), true);
        $this->assertSame('Export this progress', $data['entries'][0]['content']);
        $assetId = app(PersonalExportScope::class)->media($owner)->first()->id;
        $this->assertNotFalse($zip->locateName('media/'.$assetId.'.webp'));
        $zip->close();
        ModerationAction::factory()->create(['target_type' => 'entry', 'target_id' => $entry['id'],
            'action_type' => 'restrict_distribution', 'starts_at' => now()->subMinute()]);
        $this->assertSame([], app(PersonalExportScope::class)->trackingEntries($owner)->all());
        $this->assertFalse(app(PersonalExportScope::class)->permitsManifest($owner, [], [], json_decode($export->selection, true)['entries']));
        $this->postJson('/api/v1/user/me/exports/'.$export->id.'/download', ['current_password' => 'Safe!Password123'])->assertGone();
    }
}
