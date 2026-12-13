<?php

namespace Tests\Feature\Admin\Social;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Services\Admin\ContentModerationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SocialModerationConcurrencyTest extends TestCase
{
    public function test_actual_service_serializes_social_restrictions_source_and_parent_restorations(): void
    {
        $primary = DB::connection();
        if ($primary->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent InnoDB connections executing social moderation services and source/parent lock contention.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        Notification::fake();
        config(['database.connections.social_contender' => $primary->getConfig()]);
        $second = DB::connection('social_contender');
        $second->statement('SET SESSION innodb_lock_wait_timeout=1');
        $this->assertNotSame($primary->getPdo(), $second->getPdo());
        $actor = Admin::factory()->create()->refresh();
        $other = Admin::factory()->create()->refresh();
        $owner = User::factory()->create(['date_of_birth' => '1990-01-01', 'account_visibility' => 'public', 'account_status' => 'active']);
        $tracker = Tracker::factory()->create(['user_id' => $owner->id, 'visibility' => 'shared']);
        $entry = Entry::factory()->create(['tracker_id' => $tracker->id, 'visibility' => 'shared']);
        $post = Post::factory()->published()->create(['user_id' => $owner->id, 'entry_id' => $entry->id]);
        $comment = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $owner->id]);
        $reply = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $owner->id, 'parent_id' => $comment->id]);
        $service = app(ContentModerationService::class);
        try {
            $postAction = $primary->transaction(function () use ($service, $actor, $other, $post) {
                $first = $service->apply($this->request($actor, key: 'same-post-fixture'), 'post', $post->id, 'restrict');
                $this->waits(fn () => $service->apply($this->request($other), 'post', $post->id, 'restrict'));

                return $first['moderation_action_id'];
            });
            $replay = $service->apply($this->request($actor, key: 'same-post-fixture'), 'post', $post->id, 'restrict');
            $this->assertSame($postAction, $replay['moderation_action_id']);
            $commentAction = $primary->transaction(function () use ($service, $actor, $other, $comment) {
                $first = $service->apply($this->request($actor), 'comment', $comment->id, 'restrict');
                $this->waits(fn () => $service->apply($this->request($other), 'comment', $comment->id, 'restrict'));

                return $first['moderation_action_id'];
            });
            $primary->transaction(function () use ($service, $actor, $other, $entry, $post, $postAction) {
                $service->apply($this->request($actor), 'entry', $entry->id, 'restrict');
                $this->waits(fn () => $service->apply($this->request($other, $postAction), 'post', $post->id, 'restore'));
            });
            $restored = $service->apply($this->request($actor, $postAction), 'post', $post->id, 'restore');
            $this->assertTrue($restored['restricted']);
            $this->assertFalse($restored['distribution_eligible']);
            $primary->transaction(function () use ($service, $actor, $other, $post, $comment, $commentAction) {
                $service->apply($this->request($actor), 'post', $post->id, 'restrict');
                $this->waits(fn () => $service->apply($this->request($other, $commentAction), 'comment', $comment->id, 'restore'));
            });
            $replyAction = $service->apply($this->request($actor), 'comment', $reply->id, 'restrict')['moderation_action_id'];
            $primary->transaction(function () use ($service, $actor, $other, $comment, $commentAction, $reply, $replyAction) {
                $result = $service->apply($this->request($actor, $commentAction), 'comment', $comment->id, 'restore');
                $this->assertTrue($result['restricted']);
                $this->waits(fn () => $service->apply($this->request($other, $commentAction), 'comment', $comment->id, 'restore'));
                $this->waits(fn () => $service->apply($this->request($other, $replyAction), 'comment', $reply->id, 'restore'));
            });
            $this->assertSame(1, DB::table('moderation_actions')->where('target_type', 'comment')->where('target_id', $reply->id)->where('status', 'active')->count());
            $this->assertSame(1, DB::table('content_moderation_requests')->where('admin_id', $actor->id)->count());
        } finally {
            DB::setDefaultConnection('tests');
            DB::table('moderation_actions')->whereIn('admin_id', [$actor->id, $other->id])->delete();
            DB::table('audit_logs')->whereIn('actor_id', [$actor->id, $other->id])->delete();
            $owner->delete();
            $actor->delete();
            $other->delete();
            DB::purge('social_contender');
        }
    }

    private function request(Admin $actor, ?int $action = null, ?string $key = null): Request
    {
        $request = Request::create('/api/v1/admin/social', 'POST', ['reason' => 'Concurrent social moderation fixture.'] + ($action ? ['moderation_action_id' => $action] : []));
        if ($key) {
            $request->headers->set('Idempotency-Key', $key);
        }
        $request->setUserResolver(fn () => $actor);
        $session = new Store('admin', new ArraySessionHandler(30));
        $session->put('admin_auth_version', $actor->auth_version);
        $request->setLaravelSession($session);

        return $request;
    }

    private function waits(callable $operation): void
    {
        DB::setDefaultConnection('social_contender');
        try {
            $operation();
            $this->fail('Competing service action bypassed resource locks.');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            DB::setDefaultConnection('tests');
        }
    }
}
