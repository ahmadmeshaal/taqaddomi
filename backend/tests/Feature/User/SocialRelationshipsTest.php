<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Social\UserFollow;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SocialRelationshipsTest extends TestCase
{
    use RefreshDatabase;

    private array $sessions = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_public_follow_is_idempotent_and_paginated_using_accepted_edges(): void
    {
        $owner = $this->member(['account_visibility' => 'public']);
        $actor = $this->member();
        $this->asMember($actor);
        $this->get('/users/'.$owner->username)->assertOk()->assertSee($this->action($owner, 'follow'), false);
        $this->post($this->action($owner, 'follow'))->assertRedirect(route('pages.relationships', 'following'));
        $this->post($this->action($owner, 'follow'))->assertRedirect();
        $this->post($this->action($actor, 'follow'))->assertUnprocessable();
        $this->assertDatabaseCount('user_follows', 1);
        $this->assertNotNull(UserFollow::firstOrFail()->accepted_at);

        foreach (User::factory()->count(15)->create(['date_of_birth' => '1990-01-01', 'email_verified_at' => now()]) as $person) {
            $this->edge($person, $owner, 'accepted');
        }
        $pending = $this->member();
        $this->edge($pending, $owner, 'pending');
        $this->get('/users/'.$owner->username)->assertOk()->assertViewHas('stats', fn ($stats) => $stats['followers'] === 0);
        $this->asMember($owner);
        $this->get('/app/profile')->assertOk()->assertViewHas('stats', fn ($stats) => $stats['followers'] === 16);
        $this->get('/app/relationships/followers')->assertOk()->assertViewHas('people', fn ($page) => $page->total() === 16 && $page->count() === 15);
        $this->get('/app/relationships/followers?page=2')->assertOk()->assertViewHas('people', fn ($page) => $page->count() === 1)
            ->assertDontSee($pending->username);
        $this->asMember($actor)->post($this->action($owner, 'unfollow'))->assertRedirect();
        $this->asMember($owner)->get('/app/relationships/followers')->assertOk()->assertViewHas('people', fn ($page) => $page->total() === 15);
    }

    public function test_private_request_accept_reject_cancel_remove_and_field_projection(): void
    {
        $owner = $this->member(['bio' => 'Selected biography', 'city' => 'Hidden city', 'profile_preferences' => ['show_bio' => true]]);
        $actor = $this->member();
        $person = route('pages.relationships.person', $owner->username);
        $this->get($person)->assertRedirect('/login');
        $this->asMember($actor);
        $this->get('/app/relationships/lookup?username='.$owner->username)->assertRedirect($person);
        $this->get($person)->assertOk()->assertDontSee('Selected biography')->assertDontSee('Hidden city');
        $this->post($this->action($owner, 'follow'))->assertRedirect(route('pages.relationships', 'outgoing'));
        $this->assertDatabaseHas('user_follows', ['follower_id' => $actor->id, 'following_id' => $owner->id, 'status' => 'pending', 'accepted_at' => null]);
        $this->post($this->action($owner, 'accept'))->assertRedirect();
        $this->get($person)->assertOk()->assertDontSee('Selected biography');
        $this->post($this->action($owner, 'cancel'))->assertRedirect();
        $this->assertDatabaseCount('user_follows', 0);

        $this->post($this->action($owner, 'follow'))->assertRedirect();
        $this->asMember($owner)->post($this->action($actor, 'reject'))->assertRedirect();
        $this->assertDatabaseCount('user_follows', 0);
        $this->asMember($actor)->post($this->action($owner, 'follow'))->assertRedirect();
        $this->asMember($owner)->post($this->action($actor, 'accept'))->assertRedirect();
        $this->asMember($actor)->get($person)->assertOk()->assertSee('Selected biography')->assertDontSee('Hidden city');
        $this->get('/users/'.$owner->username)->assertNotFound();
        $this->getJson('/api/v1/user/profiles/'.$owner->username)->assertNotFound();
        $this->post($this->action($owner, 'cancel'))->assertRedirect();
        $this->assertDatabaseCount('user_follows', 1);
        $this->asMember($owner)->post($this->action($actor, 'remove'))->assertRedirect();
        $this->asMember($actor)->get($person)->assertOk()->assertDontSee('Selected biography');
    }

    public function test_trackers_and_entries_keep_independent_access_and_block_clears_both_directions(): void
    {
        $owner = $this->member(['account_visibility' => 'public']);
        $actor = $this->member(['account_visibility' => 'public']);
        $shared = Tracker::factory()->for($owner, 'user')->create(['visibility' => 'shared', 'type' => 'journey']);
        $private = Tracker::factory()->for($owner, 'user')->create(['visibility' => 'private', 'type' => 'journey']);
        $members = Tracker::factory()->for($owner, 'user')->create(['visibility' => 'members_only', 'type' => 'journey']);
        Entry::factory()->create(['tracker_id' => $shared->id, 'visibility' => 'private', 'content' => 'Protected entry text']);
        $this->asMember($actor);
        $this->get('/trackers/'.$shared->id)->assertOk()->assertSee($this->trackerAction($shared, 'follow'), false);
        $this->post($this->trackerAction($shared, 'follow'))->assertRedirect('/trackers/'.$shared->id);
        $this->post($this->trackerAction($shared, 'follow'))->assertRedirect();
        $this->assertDatabaseCount('tracker_follows', 1);
        $this->get('/trackers/'.$shared->id)->assertOk()->assertDontSee('Protected entry text');
        $this->post($this->trackerAction($private, 'follow'))->assertNotFound();
        $this->post($this->trackerAction($members, 'follow'))->assertNotFound();
        $this->get('/app/relationships/trackers')->assertOk()->assertSee($shared->title);
        $shared->update(['visibility' => 'private']);
        $this->get('/app/relationships/trackers')->assertOk()->assertDontSee($shared->title);
        $this->post($this->trackerAction($shared, 'unfollow'))->assertRedirect(route('pages.relationships.trackers'));
        $this->assertDatabaseCount('tracker_follows', 0);
        $shared->update(['visibility' => 'shared']);
        $this->post($this->trackerAction($shared, 'follow'))->assertRedirect();
        $this->edge($owner, $actor, 'pending');
        $this->edge($actor, $owner, 'accepted');

        $this->post($this->action($owner, 'block'))->assertRedirect();
        $this->assertDatabaseCount('user_follows', 0);
        $this->assertDatabaseCount('tracker_follows', 0);
        $this->get('/trackers/'.$shared->id)->assertNotFound();
        $this->asMember($owner)->post($this->action($actor, 'follow'))->assertNotFound();
        $this->get('/users/'.$actor->username)->assertNotFound();
        $this->post($this->action($actor, 'unblock'))->assertRedirect();
        $this->assertDatabaseCount('blocks', 1);
        $this->asMember($actor)->post($this->action($owner, 'unblock'))->assertRedirect();
        $this->assertDatabaseCount('blocks', 0);
        $this->assertDatabaseCount('user_follows', 0);
    }

    public function test_minors_can_request_and_approve_without_public_discovery(): void
    {
        $minor = $this->member(['date_of_birth' => today()->subYears(16), 'city' => 'Minor city',
            'external_links' => ['https://example.test'], 'profile_preferences' => ['show_city' => true, 'show_links' => true]]);
        $adult = $this->member(['account_visibility' => 'public']);
        $this->asMember($minor)->post($this->action($adult, 'follow'))->assertRedirect();
        $this->assertDatabaseHas('user_follows', ['follower_id' => $minor->id, 'following_id' => $adult->id, 'status' => 'pending']);
        $this->asMember($adult)->post($this->action($minor, 'accept'))->assertRedirect();
        $this->post($this->action($minor, 'follow'))->assertRedirect();
        $this->assertDatabaseHas('user_follows', ['follower_id' => $adult->id, 'following_id' => $minor->id, 'status' => 'pending']);
        $this->asMember($minor)->post($this->action($adult, 'accept'))->assertRedirect();
        $this->asMember($adult)->get('/users/'.$minor->username)->assertNotFound();
        $this->get(route('pages.relationships.person', $minor->username))->assertOk()
            ->assertDontSee('Minor city')->assertDontSee('https://example.test');
        $unverified = $this->member(['email_verified_at' => null]);
        $this->asMember($unverified)->post($this->action($adult, 'follow'))->assertNotFound();
    }

    public function test_lifecycle_removes_user_and_tracker_edges_and_keeps_blocks(): void
    {
        foreach (['deactivate' => 'DEACTIVATE', 'delete' => 'DELETE'] as $operation => $confirmation) {
            $actor = $this->member(['password' => 'Safe!Password123']);
            $other = $this->member();
            $this->edge($actor, $other, 'accepted');
            $this->edge($other, $actor, 'pending');
            $tracker = Tracker::factory()->for($other, 'user')->create();
            $actor->followedTrackers()->attach($tracker->id);
            $blocked = $this->member();
            $actor->blockedUsers()->attach($blocked->id);
            $this->asMember($actor)->withCredentials()->postJson('/api/v1/user/me/lifecycle', [
                'action' => $operation, 'confirmation' => $confirmation, 'acknowledged' => true, 'current_password' => 'Safe!Password123',
            ])->assertOk();
            $this->assertDatabaseCount('user_follows', 0);
            $this->assertDatabaseCount('tracker_follows', 0);
            $this->assertTrue(DB::table('blocks')->where('blocker_id', $actor->id)->exists());
        }
    }

    public function test_restoring_an_account_deactivated_before_u07_clears_legacy_follows(): void
    {
        $actor = $this->member(['account_status' => 'deactivated', 'deactivated_at' => now()]);
        $other = $this->member();
        $this->edge($actor, $other, 'accepted');
        $this->edge($other, $actor, 'pending');
        $this->withCredentials();
        $response = $this->postJson('/api/v1/user/lifecycle/prove', [
            'identity' => $actor->email, 'password' => 'Safe!Password123',
        ])->assertOk();
        $cookie = config('session.cookie');
        $this->withUnencryptedCookie($cookie, $response->getCookie($cookie, false)->getValue());
        $this->postJson('/api/v1/user/lifecycle/restore', ['confirmation' => 'REACTIVATE', 'reviewed_visibility' => true])->assertOk();
        $this->assertDatabaseCount('user_follows', 0);
    }

    private function member(array $overrides = []): User
    {
        return User::factory()->create($overrides + ['password' => 'Safe!Password123', 'date_of_birth' => '1990-01-01',
            'account_visibility' => 'private', 'email_verified_at' => now()]);
    }

    private function asMember(User $user): self
    {
        Auth::forgetGuards();
        $cookie = config('session.cookie');
        if (! isset($this->sessions[$user->id])) {
            $this->withUnencryptedCookie($cookie, '');
            $response = $this->post('/login', ['identity' => $user->email, 'password' => 'Safe!Password123']);
            $response->assertRedirect('/app');
            $this->sessions[$user->id] = $response->getCookie($cookie, false)->getValue();
            Auth::forgetGuards();
        }

        return $this->withUnencryptedCookie($cookie, $this->sessions[$user->id]);
    }

    private function edge(User $actor, User $target, string $status): void
    {
        UserFollow::forceCreate(['follower_id' => $actor->id, 'following_id' => $target->id,
            'status' => $status, 'accepted_at' => $status === 'accepted' ? now() : null]);
    }

    private function action(User $target, string $operation): string
    {
        return route('pages.relationships.change', ['target' => $target->username, 'operation' => $operation]);
    }

    private function trackerAction(Tracker $tracker, string $operation): string
    {
        return route('pages.relationships.tracker-change', ['tracker' => $tracker->id, 'operation' => $operation]);
    }
}
