<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Admin\SystemSetting;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Social\UserFollow;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class PostInteractionsTest extends AdminAuthTestCase
{
    private array $userSessions = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_comment_reply_and_tombstone_lifecycle_with_independent_pagination(): void
    {
        $post = $this->postFixture();
        $actor = $this->member();
        $base = '/app/posts/'.$post->id.'/comments';
        $this->asUser($actor)->post($base, ['content' => '<b>First thought</b>'])->assertRedirect();
        $root = $post->rootComments()->firstOrFail();
        $this->post($base.'/'.$root->id.'/replies', ['content' => 'A reply'])->assertRedirect();
        $reply = $root->replies()->firstOrFail();
        $this->post($base.'/'.$reply->id.'/replies', ['content' => 'Nested reply'])->assertNotFound();
        $foreign = Comment::factory()->create(['post_id' => $this->postFixture()->id, 'user_id' => $actor->id]);
        $this->post($base.'/'.$foreign->id.'/replies', ['content' => 'Cross post'])->assertNotFound();
        $this->patch($base.'/'.$root->id, ['content' => '<script>Changed comment</script>'])->assertRedirect();
        $this->get('/posts/'.$post->id)->assertOk()->assertSee('<script>Changed comment</script>')->assertDontSee('<script>Changed comment</script>', false);
        $this->get('/posts/'.$post->id.'/comments/'.$root->id.'/replies')->assertOk()->assertSee('A reply');

        $stranger = $this->member();
        $this->asUser($stranger)->delete($base.'/'.$root->id)->assertNotFound();
        Comment::factory()->count(12)->create(['post_id' => $post->id, 'parent_id' => $root->id, 'user_id' => $actor->id]);
        Comment::factory()->count(12)->create(['post_id' => $post->id, 'parent_id' => null, 'user_id' => $actor->id]);
        $this->get('/posts/'.$post->id.'?page=2')->assertOk()->assertViewHas('comments', fn ($rows) => $rows->count() === 1 && $rows->total() === 13);
        $thread = '/posts/'.$post->id.'/comments/'.$root->id.'/replies?page=2';
        $this->get($thread)->assertOk()->assertViewHas('comments', fn ($rows) => $rows->count() === 1 && $rows->total() === 13);
        $this->asUser($actor)->delete($base.'/'.$root->id)->assertRedirect();
        $this->assertSoftDeleted('comments', ['id' => $root->id]);
        $this->get($thread)->assertOk()->assertViewHas('thread', fn ($row) => $row['removed'] && ! isset($row['content'], $row['author']))
            ->assertDontSee('Changed comment');
        $this->get('/posts/'.$post->id)->assertViewHas('post', fn ($card) => $card['engagement']['comments'] === 25);
        $this->post($base.'/'.$root->id.'/replies', ['content' => 'Reply to a removed root'])->assertNotFound();
    }

    public function test_reactions_and_saves_are_unique_and_do_not_bypass_post_access(): void
    {
        $owner = $this->member();
        $post = $this->postFixture($owner, ['visibility' => 'followers']);
        $other = $this->member();
        $this->accepted($other, $owner);
        $path = '/app/posts/'.$post->id;
        $this->asUser($other)->put($path.'/reaction', ['type' => 'cheer'])->assertRedirect();
        $this->put($path.'/reaction', ['type' => 'love'])->assertRedirect();
        $this->put($path.'/save')->assertRedirect();
        $this->put($path.'/save')->assertRedirect();
        $this->assertDatabaseCount('saved_posts', 1);
        $this->assertDatabaseCount('reactions', 1);
        $this->get('/app/saved-posts')->assertOk()->assertSee($post->content);
        $this->get('/posts/'.$post->id)->assertViewHas('post', fn ($card) => $card['engagement']['counts'] === ['love' => 1]);
        $this->delete($path.'/reaction')->assertRedirect();
        $this->assertDatabaseCount('reactions', 0);
        $this->delete($path.'/save')->assertRedirect();
        $this->assertDatabaseCount('saved_posts', 0);
        $this->put($path.'/save')->assertRedirect();
        $this->post($path.'/comments', ['content' => 'Former follower observation'])->assertRedirect();
        UserFollow::query()->delete();
        $this->get('/app/saved-posts')->assertOk()->assertViewHas('posts', fn ($rows) => $rows->total() === 0)->assertDontSee($post->content);
        $this->delete($path.'/save')->assertNotFound();
        $this->put($path.'/reaction', ['type' => 'love'])->assertNotFound();
        $this->asUser($owner)->get('/posts/'.$post->id)->assertOk()->assertDontSee('Former follower observation');

        $this->accepted($other, $owner);
        $this->post(route('pages.relationships.change', ['target' => $other->username, 'operation' => 'block']))->assertRedirect();
        $this->asUser($other)->get('/app/saved-posts')->assertOk()->assertDontSee($post->content);
        $this->get('/posts/'.$post->id)->assertNotFound();
        $post->forceFill(['status' => 'removed'])->save();
        $this->asUser($owner)->post($path.'/comments', ['content' => 'Removed post'])->assertNotFound();
    }

    public function test_private_commenters_share_only_with_accepted_followers_and_the_post_audience(): void
    {
        $owner = $this->member();
        $post = $this->postFixture($owner, ['visibility' => 'followers']);
        $private = $this->member(['account_visibility' => 'private', 'full_name' => 'Private Author Full Name']);
        $viewer = $this->member();
        $this->accepted($private, $owner);
        $this->accepted($viewer, $owner);
        $this->asUser($private)->post('/app/posts/'.$post->id.'/comments', ['content' => 'Private-author observation'])->assertRedirect();
        $root = $post->rootComments()->firstOrFail();
        $this->asUser($viewer)->get('/posts/'.$post->id)->assertOk()->assertDontSee('Private-author observation');
        $this->post('/app/posts/'.$post->id.'/comments/'.$root->id.'/replies', ['content' => 'Hidden parent'])->assertNotFound();
        $this->accepted($viewer, $private);
        $this->get('/posts/'.$post->id)->assertOk()->assertSee('Private-author observation')->assertSee('@'.$private->username)
            ->assertDontSee('Private Author Full Name');
        $this->post('/app/posts/'.$post->id.'/comments/'.$root->id.'/replies', ['content' => 'Authorized reply'])->assertRedirect();
        ModerationAction::factory()->create(['target_type' => 'comment', 'target_id' => $root->id, 'action_type' => 'restrict_distribution']);
        $this->get('/posts/'.$post->id)->assertOk()->assertViewHas('post', fn ($card) => $card['engagement']['comments'] === 0);
        $this->get('/posts/'.$post->id.'/comments/'.$root->id.'/replies')->assertNotFound();
    }

    public function test_minors_can_save_and_report_but_cannot_comment_or_react_and_drafts_never_interact(): void
    {
        $post = $this->postFixture();
        $minor = $this->member(['date_of_birth' => today()->subYears(16), 'account_visibility' => 'private']);
        $path = '/app/posts/'.$post->id;
        $this->asUser($minor)->put($path.'/reaction', ['type' => 'cheer'])->assertForbidden();
        $this->post($path.'/comments', ['content' => 'Underage message'])->assertForbidden();
        $this->put($path.'/save')->assertRedirect();
        $this->post($path.'/report', ['reason' => 'privacy'])->assertRedirect();
        $this->assertDatabaseHas('reports', ['reporter_id' => $minor->id, 'reportable_id' => $post->id, 'status' => 'pending']);
        $this->assertDatabaseCount('comments', 0);
        $this->assertDatabaseCount('reactions', 0);
        $draft = Post::factory()->create(['user_id' => $minor->id, 'visibility' => 'private']);
        $this->get('/posts/'.$draft->id)->assertOk()->assertViewHas('post', fn ($card) => $card['engagement'] === null);
        $this->put('/app/posts/'.$draft->id.'/save')->assertNotFound();
        $unverified = $this->member(['email_verified_at' => null]);
        $this->asUser($unverified)->post($path.'/comments', ['content' => 'Unverified comment'])->assertForbidden();
        $post->forceFill(['status' => 'unpublished', 'visibility' => 'private'])->save();
        $this->asUser($minor)->get('/app/saved-posts')->assertOk()->assertDontSee($post->content);
    }

    public function test_user_reports_create_exact_review_cases_and_keep_reporter_and_description_private(): void
    {
        $owner = $this->member();
        $actor = $this->member();
        $post = $this->postFixture($owner, ['visibility' => 'followers', 'content' => 'Post evidence marker']);
        $this->accepted($actor, $owner);
        $comment = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $owner->id, 'content' => 'Comment evidence marker']);
        $path = '/app/posts/'.$post->id;
        $description = 'Reporter private note';
        $this->asUser($actor)->post($path.'/report', ['reason' => 'privacy', 'description' => $description])->assertRedirect()->assertSessionHas('post_report_submitted');
        $this->get('/posts/'.$post->id)->assertOk()->assertDontSee($description);
        $this->post($path.'/report', ['reason' => 'spam'])->assertRedirect();
        $this->post($path.'/comments/'.$comment->id.'/report', ['reason' => 'harassment'])->assertRedirect();
        $this->assertDatabaseCount('reports', 2);
        $this->assertDatabaseCount('moderation_actions', 0);
        $report = Report::where('reportable_type', 'post')->firstOrFail();
        $commentReport = Report::where('reportable_type', 'comment')->firstOrFail();
        $this->assertSame($description, $report->description);
        $this->assertNull($report->evidence);
        $this->assertSame('normal', $report->priority);
        SystemSetting::create(['key' => 'moderation.reports_enabled', 'value' => false]);
        $this->post($path.'/report', ['reason' => 'other'])->assertForbidden();

        [$admin, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($admin, $codes[0]);
        $this->adminRequest('GET', 'reports/'.$report->id.'/evidence', $login)->assertConflict();
        $this->adminRequest('POST', 'reports/'.$report->id.'/claim', $login)->assertOk();
        $this->adminRequest('GET', 'reports/'.$report->id.'/evidence', $login)->assertOk()
            ->assertJsonPath('data.content.content', 'Post evidence marker')->assertDontSee($description)->assertDontSee($actor->username);
        $this->adminRequest('GET', 'comments/'.$comment->id.'?report_id='.$report->id, $login)->assertNotFound();
        $this->adminRequest('POST', 'reports/'.$commentReport->id.'/claim', $login)->assertOk();
        $this->adminRequest('GET', 'reports/'.$commentReport->id.'/evidence', $login)->assertOk()
            ->assertJsonPath('data.content.content', 'Comment evidence marker')->assertDontSee('Post evidence marker');
        $this->assertSame(2, DB::table('reports')->where('reporter_id', $actor->id)->count());
    }

    private function postFixture(?User $owner = null, array $fields = []): Post
    {
        return Post::factory()->published()->create($fields + ['user_id' => ($owner ?? $this->member())->id]);
    }

    private function member(array $fields = []): User
    {
        return User::factory()->create($fields + ['password' => 'Safe!Password123', 'date_of_birth' => '1990-01-01',
            'account_visibility' => 'public', 'email_verified_at' => now()]);
    }

    private function accepted(User $follower, User $owner): void
    {
        UserFollow::forceCreate(['follower_id' => $follower->id, 'following_id' => $owner->id, 'status' => 'accepted', 'accepted_at' => now()]);
    }

    private function asUser(User $user): self
    {
        Auth::forgetGuards();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.(1 + $user->id % 253)]);
        $cookie = config('session.cookie');
        if (! isset($this->userSessions[$user->id])) {
            $response = $this->withUnencryptedCookie($cookie, '')->post('/login', [
                'identity' => $user->email, 'password' => 'Safe!Password123',
            ])->assertRedirect('/app');
            $this->userSessions[$user->id] = $response->getCookie($cookie, false)->getValue();
            Auth::forgetGuards();
        }

        return $this->withUnencryptedCookie($cookie, $this->userSessions[$user->id]);
    }
}
