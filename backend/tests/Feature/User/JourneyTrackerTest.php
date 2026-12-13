<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Social\Post;
use App\Models\Tracking\Category;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tag;
use App\Models\Tracking\Tracker;
use App\Services\Account\UserProfiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JourneyTrackerTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/user/trackers';

    private function login(array $attributes = []): User
    {
        $this->withCredentials()->withServerVariables(['REMOTE_ADDR' => '10.9.'.random_int(1, 254).'.'.random_int(1, 254)]);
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

    public function test_private_creation_taxonomy_and_fixed_local_day_one(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 12)->setTime(23, 30));
        $user = $this->login();
        app(UserProfiles::class)->settings($user)->update(['timezone' => 'Asia/Amman']);
        $category = Category::factory()->create(['is_active' => true]);
        $tag = Tag::factory()->create(['is_active' => true]);
        $id = $this->postJson(self::API, ['title' => 'Arabic العربية', 'category_id' => $category->id, 'tag_ids' => [$tag->id]])
            ->assertCreated()->assertJsonPath('data.day', 1)->assertJsonPath('data.visibility', 'private')
            ->assertJsonPath('data.tags.0.id', $tag->id)->assertJsonPath('data.category.id', $category->id)->json('data.id');
        $tracker = Tracker::findOrFail($id);
        $this->assertSame('Asia/Amman', $tracker->timezone);
        $this->assertSame('2026-12-13', $tracker->start_date->toDateString());
        $this->patchJson(self::API.'/'.$id, ['start_date' => '2026-12-01'])->assertUnprocessable();
        $this->patchJson(self::API.'/'.$id, ['target_date' => '2026-12-01'])->assertUnprocessable();
        $this->postJson(self::API, ['title' => 'A habit', 'type' => 'habit'])->assertUnprocessable();
        $tag->update(['is_active' => false]);
        $this->patchJson(self::API.'/'.$id, ['tag_ids' => [$tag->id]])->assertUnprocessable();
        $this->postJson(self::API, ['title' => 'Cannot publish', 'visibility' => 'public'])->assertUnprocessable();
    }

    public function test_lifecycle_and_owner_only_mutations(): void
    {
        $user = $this->login();
        $id = $this->postJson(self::API, ['title' => 'Journey'])->assertCreated()->json('data.id');
        $foreign = Tracker::factory()->create(['type' => 'journey', 'visibility' => 'private']);
        $this->getJson(self::API.'/'.$foreign->id)->assertNotFound();
        $this->patchJson(self::API.'/'.$foreign->id, ['title' => 'Other'])->assertNotFound();
        $this->postJson(self::API.'/'.$foreign->id.'/archive')->assertNotFound();
        $this->postJson(self::API.'/'.$id.'/complete')->assertOk()->assertJsonPath('data.status', 'completed');
        $this->postJson(self::API.'/'.$id.'/complete')->assertConflict();
        $this->postJson(self::API.'/'.$id.'/archive')->assertOk()->assertJsonPath('data.archived', true);
        $this->postJson(self::API.'/'.$id.'/reopen')->assertConflict();
        $this->postJson(self::API.'/'.$id.'/restore')->assertOk()->assertJsonPath('data.status', 'completed');
        $this->postJson(self::API.'/'.$id.'/reopen')->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertCount(5, $user->trackers()->findOrFail($id)->statusEvents);
    }

    public function test_public_profile_and_detail_respect_moderation_membership_and_blocks(): void
    {
        $owner = $this->login(['email_verified_at' => now(), 'account_visibility' => 'public']);
        $id = $this->postJson(self::API, ['title' => 'Public journey', 'visibility' => 'public'])->assertCreated()->json('data.id');
        Tracker::factory()->for($owner, 'user')->create(['type' => 'journey', 'visibility' => 'members_only', 'archived_at' => null]);
        $this->getJson('/api/v1/user/profiles/'.$owner->username.'/trackers')->assertOk()->assertJsonCount(1, 'data');
        $restricted = ModerationAction::factory()->create(['target_type' => 'tracker', 'target_id' => $id, 'action_type' => 'restrict_distribution']);
        $this->patchJson(self::API.'/'.$id, ['visibility' => 'public'])->assertUnprocessable();
        $this->getJson('/api/v1/user/profiles/'.$owner->username.'/trackers')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/user/auth/logout')->assertOk();
        $viewer = $this->login();
        $this->getJson(self::API.'/'.$id)->assertNotFound();
        $restricted->forceFill(['revoked_at' => now()])->save();
        $this->getJson(self::API.'/'.$id)->assertOk()->assertJsonMissingPath('data.user_id');
        DB::table('blocks')->insert(['blocker_id' => $viewer->id, 'blocked_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson(self::API.'/'.$id)->assertNotFound();
        $this->getJson('/api/v1/user/profiles/'.$owner->username.'/trackers')->assertNotFound();
    }

    public function test_minor_and_paginated_owner_filters(): void
    {
        $owner = $this->login(['email_verified_at' => now(), 'date_of_birth' => now()->subYears(16)->toDateString()]);
        $this->postJson(self::API, ['title' => 'Attempt', 'visibility' => 'public'])->assertUnprocessable();
        foreach (['Journey % Beta', 'Journey % Alpha', 'Journey Alpha'] as $title) {
            Tracker::factory()->for($owner, 'user')->create(['title' => $title, 'type' => 'journey', 'status' => 'active', 'archived_at' => null]);
        }
        Tracker::factory()->for($owner, 'user')->create(['title' => 'Journey % Habit', 'type' => 'habit', 'status' => 'active', 'archived_at' => null]);
        $this->getJson(self::API.'?q=%25&status=active&sort=title&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.title', 'Journey % Alpha');
        $this->getJson(self::API.'?q=%25&status=active&sort=title&per_page=1&page=2')
            ->assertOk()->assertJsonPath('data.0.title', 'Journey % Beta');
    }

    public function test_archived_legacy_shared_content_does_not_republish_on_restore(): void
    {
        $owner = $this->login(['email_verified_at' => now(), 'account_visibility' => 'public']);
        $tracker = Tracker::factory()->for($owner, 'user')->create([
            'type' => 'journey', 'status' => 'completed', 'visibility' => 'shared', 'archived_at' => now(),
        ]);
        $entry = Entry::factory()->create(['tracker_id' => $tracker->id, 'visibility' => 'shared']);
        $post = Post::factory()->published()->create(['user_id' => $owner->id, 'entry_id' => $entry->id]);
        $this->getJson('/api/v1/user/profiles/'.$owner->username.'/trackers')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson(self::API.'/'.$tracker->id.'/restore')->assertOk()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.visibility', 'private');
        $this->patchJson(self::API.'/'.$tracker->id, ['visibility' => 'public'])->assertOk();
        $this->assertSame('private', $entry->refresh()->visibility);
        $this->assertSame('unpublished', $post->refresh()->status);
    }
}
