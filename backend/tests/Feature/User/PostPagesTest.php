<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Social\Post;
use App\Models\Social\UserFollow;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Services\Admin\ModerationContentAccess;
use App\Services\Admin\SocialManagementQueries;
use App\Services\Social\PublishPosts;
use App\Services\Tracking\JourneyEntryMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PostPagesTest extends TestCase
{
    use RefreshDatabase;

    private array $sessions = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_standalone_create_replay_edit_conflict_and_retained_removal(): void
    {
        $owner = $this->member();
        $this->get('/app/posts/create')->assertRedirect('/login');
        $this->asMember($owner)->get('/app/posts/create')->assertOk()->assertSee('name="request_id"', false);
        $body = ['content' => 'Original observation', 'link' => 'https://example.test/update', 'visibility' => 'public', 'request_id' => (string) Str::uuid()];
        $this->post('/app/posts', $body)->assertRedirect();
        $post = Post::firstOrFail();
        $this->post('/app/posts', $body)->assertRedirect('/posts/'.$post->id);
        $this->post('/app/posts', ['content' => 'Changed payload'] + $body)->assertConflict();
        $this->assertDatabaseCount('posts', 1);

        $version = app(PublishPosts::class)->version($post);
        $attachment = $post->attachments()->firstOrFail();
        $this->patch('/app/posts/'.$post->id, ['content' => 'Edited observation', 'visibility' => 'private',
            'remove_attachments' => [$attachment->id], 'version' => $version])->assertRedirect('/posts/'.$post->id);
        $this->patch('/app/posts/'.$post->id, ['content' => 'Stale edit', 'visibility' => 'public', 'version' => $version])->assertConflict();
        $this->get('/posts/'.$post->id)->assertOk()->assertSee('Edited observation')->assertDontSee('https://example.test/update');
        $this->guest()->get('/posts/'.$post->id)->assertNotFound();

        $stranger = $this->member();
        $this->asMember($stranger)->get('/app/posts/'.$post->id.'/edit')->assertNotFound();
        $this->delete('/app/posts/'.$post->id)->assertNotFound();
        $this->patch('/app/posts/'.$post->id, ['content' => 'Foreign edit', 'visibility' => 'public', 'version' => $version])->assertNotFound();
        $this->asMember($owner)->delete('/app/posts/'.$post->id)->assertRedirect(route('pages.profile', ['tab' => 'posts']));
        $this->get('/posts/'.$post->id)->assertNotFound();
        $this->assertDatabaseHas('posts', ['id' => $post->id, 'status' => 'removed', 'content' => 'Edited observation']);
        $this->post('/app/posts', $body)->assertConflict();
    }

    public function test_post_counts_and_pages_follow_audience_and_exact_blocking(): void
    {
        $owner = $this->member();
        $follower = $this->member();
        $pending = $this->member();
        UserFollow::forceCreate(['follower_id' => $follower->id, 'following_id' => $owner->id, 'status' => 'accepted', 'accepted_at' => now()]);
        UserFollow::forceCreate(['follower_id' => $pending->id, 'following_id' => $owner->id, 'status' => 'pending']);
        Post::factory()->count(9)->published()->create(['user_id' => $owner->id, 'content' => 'Public observation']);
        $restricted = Post::factory()->published()->create(['user_id' => $owner->id, 'content' => 'After moderation']);
        ModerationAction::factory()->create(['target_type' => 'post', 'target_id' => $restricted->id, 'action_type' => 'restrict_distribution']);
        $this->asMember($owner)->post('/app/posts', $this->body('Follower observation', 'followers'))->assertRedirect();
        $followPost = Post::latest('id')->firstOrFail();
        $this->post('/app/posts', $this->body('Owner observation'))->assertRedirect();
        $profile = '/users/'.$owner->username.'?tab=posts';

        $this->guest()->get($profile)->assertOk()->assertViewHas('posts', fn ($posts) => $posts->total() === 9 && $posts->count() === 8)
            ->assertDontSee('Follower observation')->assertDontSee('After moderation');
        $this->get($profile.'&posts_page=2')->assertOk()->assertViewHas('posts', fn ($posts) => $posts->count() === 1);
        $this->get('/posts/'.$followPost->id)->assertNotFound();
        $this->asMember($pending)->get('/posts/'.$followPost->id)->assertNotFound();
        $this->asMember($follower)->get('/posts/'.$followPost->id)->assertOk()->assertSee('Follower observation');
        $this->get($profile)->assertOk()->assertViewHas('stats', fn ($stats) => $stats['posts'] === 10);
        $this->assertFalse(app(ModerationContentAccess::class)->publicContent($followPost));
        $this->assertFalse(app(SocialManagementQueries::class)->posts()->whereKey($followPost->id)->exists());

        $this->asMember($owner)->get('/app/profile?tab=posts')->assertOk()->assertViewHas('stats', fn ($stats) => $stats['posts'] === 11);
        $this->get($profile)->assertOk()->assertViewHas('stats', fn ($stats) => $stats['posts'] === 9)->assertDontSee('Owner observation');
        $this->post(route('pages.relationships.change', ['target' => $follower->username, 'operation' => 'block']))->assertRedirect();
        $this->asMember($follower)->get('/posts/'.$followPost->id)->assertNotFound();
        $this->get($profile)->assertNotFound();
        $this->asMember($owner)->post(route('pages.relationships.change', ['target' => $follower->username, 'operation' => 'unblock']))->assertRedirect();
        $this->asMember($follower)->get('/posts/'.$followPost->id)->assertNotFound();
    }

    public function test_private_adults_can_share_with_accepted_followers_and_minors_can_only_save_drafts(): void
    {
        $owner = $this->member(['account_visibility' => 'private']);
        $viewer = $this->member();
        UserFollow::forceCreate(['follower_id' => $viewer->id, 'following_id' => $owner->id, 'status' => 'accepted', 'accepted_at' => now()]);
        $this->asMember($owner)->post('/app/posts', $this->body('No public publication', 'public'))->assertForbidden();
        $this->post('/app/posts', $this->body('Private account follower post', 'followers'))->assertRedirect();
        $post = Post::firstOrFail();
        $this->asMember($viewer)->get('/app/relationships/people/'.$owner->username)->assertOk()->assertSee('Private account follower post');
        $this->get('/users/'.$owner->username.'?tab=posts')->assertNotFound();
        foreach ([['date_of_birth' => today()->subYears(16)], ['email_verified_at' => null]] as $restriction) {
            $this->asMember($this->member($restriction))->post('/app/posts', $this->body('Draft allowed'))->assertRedirect();
            $this->post('/app/posts', $this->body('Follower publication denied', 'followers'))->assertForbidden();
            $this->post('/app/posts', $this->body('Public publication denied', 'public'))->assertForbidden();
        }
        $this->guest()->get('/posts/'.$post->id)->assertNotFound();
    }

    public function test_linking_requires_explicit_ownership_and_shared_source_and_revokes_read_access(): void
    {
        $owner = $this->member();
        $stranger = $this->member();
        $tracker = Tracker::factory()->create(['user_id' => $owner->id, 'visibility' => 'shared', 'status' => 'active', 'type' => 'journey']);
        $entry = Entry::factory()->create(['tracker_id' => $tracker->id, 'visibility' => 'private', 'content' => 'Source progress']);
        Storage::fake('local');
        $written = [];
        $entryMedia = app(JourneyEntryMedia::class);
        $entryMedia->attach($entry, $owner->id, $entryMedia->prepare(UploadedFile::fake()->image('entry.jpg'), 0), $written, 1);
        $mediaUrl = route('user.trackers.entries.media', ['id' => $tracker->id, 'entry' => $entry->id,
            'attachment' => $entry->attachments()->firstOrFail()->id, 'audience' => 'public']);
        $share = '/app/posts/share/'.$entry->id;
        $this->asMember($owner)->post($share, $this->body('Link attempt', 'public'))->assertNotFound();
        $this->assertSame('private', $entry->refresh()->visibility);
        $entry->update(['visibility' => 'shared']);
        $this->asMember($stranger)->post($share, $this->body('Foreign source', 'public'))->assertNotFound();
        $this->asMember($owner)->get($share)->assertOk();
        $this->post($share, $this->body('Caption', 'public') + ['link' => 'https://example.test/override'])
            ->assertRedirect()->assertSessionHasErrors('files');
        $body = $this->body('Caption', 'public');
        $this->post($share, $body)->assertRedirect();
        $this->post($share, $body)->assertRedirect();
        $this->post($share, $this->body('Duplicate linked post', 'public'))->assertConflict();
        $post = Post::firstOrFail();
        $this->assertSame($entry->id, $post->entry_id);
        $this->assertDatabaseCount('post_media', 0);
        $this->guest()->get('/posts/'.$post->id)->assertOk()->assertSee('Source progress')->assertSee('Caption')->assertSee($mediaUrl, false);
        $this->get($mediaUrl)->assertOk();
        $entry->update(['visibility' => 'private']);
        $this->get('/posts/'.$post->id)->assertNotFound();
        $this->get($mediaUrl)->assertNotFound();
        $this->asMember($owner)->get('/posts/'.$post->id)->assertOk()->assertDontSee('Source progress');
        $this->patch('/app/posts/'.$post->id, $this->editBody($post, 'public'))->assertNotFound();
    }

    public function test_media_streams_only_for_the_current_post_audience_and_requires_owned_attachments(): void
    {
        Storage::fake('local');
        $owner = $this->member();
        $this->asMember($owner)->withCredentials()->postJson('/app/posts', $this->body(null) + ['media_asset_id' => 123])->assertUnprocessable();
        $this->post('/app/posts', $this->body(null, 'public') + ['files' => [UploadedFile::fake()->image('photo.jpg')]])->assertRedirect();
        $photo = Post::firstOrFail();
        $asset = $photo->attachments()->firstOrFail();
        $url = route('pages.posts.media', ['post' => $photo->id, 'attachment' => $asset->id]);
        $this->guest()->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');

        $videoFile = new UploadedFile(base_path('tests/Fixtures/journey-progress.mp4'), 'progress.mp4', 'video/mp4', null, true);
        $this->asMember($owner)->post('/app/posts', $this->body(null, 'public') + ['files' => [$videoFile]])->assertRedirect();
        $video = Post::latest('id')->firstOrFail();
        $videoAttachment = $video->attachments()->firstOrFail();
        $this->guest()->get(route('pages.posts.media', ['post' => $video->id, 'attachment' => $videoAttachment->id]),
            ['Range' => 'bytes=0-31'])->assertStatus(206)->assertHeader('Content-Type', 'video/mp4');
        $this->get(route('pages.posts.media', ['post' => $video->id, 'attachment' => $asset->id]))->assertNotFound();
        $this->asMember($owner)->patch('/app/posts/'.$photo->id, $this->editBody($photo, 'followers'))->assertRedirect();
        $this->guest()->get($url)->assertNotFound();
        $follower = $this->member();
        UserFollow::forceCreate(['follower_id' => $follower->id, 'following_id' => $owner->id, 'status' => 'accepted', 'accepted_at' => now()]);
        $this->asMember($follower)->get($url)->assertOk();
        $this->asMember($owner)->delete('/app/posts/'.$photo->id)->assertRedirect();
        $this->asMember($follower)->get($url)->assertNotFound();
        Storage::disk('local')->assertExists($asset->mediaAsset->storage_path);
    }

    public function test_voluntary_recovery_leaves_posts_unpublished_and_never_restores_linked_content(): void
    {
        $owner = $this->member();
        $post = Post::factory()->published()->create(['user_id' => $owner->id]);
        $this->asMember($owner)->withCredentials()->postJson('/api/v1/user/me/lifecycle', [
            'action' => 'deactivate', 'confirmation' => 'DEACTIVATE', 'acknowledged' => true, 'current_password' => 'Safe!Password123',
        ])->assertOk();
        $this->guest()->get('/posts/'.$post->id)->assertNotFound();
        $proof = $this->postJson('/api/v1/user/lifecycle/prove', ['identity' => $owner->email, 'password' => 'Safe!Password123'])->assertOk();
        $this->withUnencryptedCookie(config('session.cookie'), $proof->getCookie(config('session.cookie'), false)->getValue());
        $this->postJson('/api/v1/user/lifecycle/restore', ['confirmation' => 'REACTIVATE', 'reviewed_visibility' => true])->assertOk();
        $this->assertSame('unpublished', $post->refresh()->status);
        $this->guest()->get('/posts/'.$post->id)->assertNotFound();
    }

    private function guest(): self
    {
        Auth::forgetGuards();

        return $this->withUnencryptedCookie(config('session.cookie'), '');
    }

    private function asMember(User $user): self
    {
        Auth::forgetGuards();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.(1 + $user->id % 253)]);
        $cookie = config('session.cookie');
        if (! isset($this->sessions[$user->id])) {
            $this->withUnencryptedCookie($cookie, '');
            $login = $this->post('/login', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertRedirect('/app');
            $this->sessions[$user->id] = $login->getCookie($cookie, false)->getValue();
            Auth::forgetGuards();
        }

        return $this->withUnencryptedCookie($cookie, $this->sessions[$user->id]);
    }

    private function member(array $overrides = []): User
    {
        return User::factory()->create($overrides + ['password' => 'Safe!Password123', 'date_of_birth' => '1990-01-01',
            'account_visibility' => 'public', 'email_verified_at' => now()]);
    }

    private function body(?string $content, string $visibility = 'private'): array
    {
        return ['content' => $content, 'visibility' => $visibility, 'request_id' => (string) Str::uuid()];
    }

    private function editBody(Post $post, string $visibility): array
    {
        return ['content' => $post->content, 'visibility' => $visibility, 'version' => app(PublishPosts::class)->version($post->refresh())];
    }
}
