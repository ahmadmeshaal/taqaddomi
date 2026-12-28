<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Social\Post;
use App\Models\Social\UserFollow;
use App\Services\Social\PostInteractions;
use App\Services\Social\SubmitPostReport;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PostInteractionConcurrencyTest extends TestCase
{
    public function test_post_interactions_lock_both_accounts_and_deduplicate_open_reports(): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires an isolated MariaDB server with concurrent InnoDB connections.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        [$author, $viewer] = User::factory()->count(2)->create(['date_of_birth' => '1990-01-01',
            'email_verified_at' => now(), 'account_visibility' => 'public'])->all();
        $post = Post::factory()->published()->create(['user_id' => $author->id, 'visibility' => 'followers']);
        UserFollow::forceCreate(['follower_id' => $viewer->id, 'following_id' => $author->id, 'status' => 'accepted', 'accepted_at' => now()]);
        config(['database.connections.interaction_contender' => DB::connection()->getConfig()]);
        $contender = DB::connection('interaction_contender');
        $contender->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $attempted = false;
        DB::listen(function ($event) use ($contender, $author, $viewer, &$attempted) {
            if ($attempted || $event->connectionName !== 'tests' || ! str_contains(strtolower($event->sql), 'for update')
                || ! str_contains($event->sql, 'users')) {
                return;
            }
            $attempted = true;
            foreach ([$author, $viewer] as $user) {
                try {
                    $contender->transaction(fn () => $contender->table('users')->where('id', $user->id)->lockForUpdate()->first());
                    $this->fail('A competing block or publication change acquired a participating account row.');
                } catch (QueryException $error) {
                    $this->assertSame(1205, $error->errorInfo[1]);
                }
            }
        });

        try {
            $interactions = app(PostInteractions::class);
            $interactions->react($viewer, $post->id, 'cheer');
            $interactions->react($viewer, $post->id, 'love');
            $reports = app(SubmitPostReport::class);
            $reports->submit($viewer, $post->id, null, ['reason' => 'privacy']);
            $reports->submit($viewer, $post->id, null, ['reason' => 'spam']);
            $this->assertTrue($attempted);
            $this->assertSame(1, DB::table('reactions')->where('post_id', $post->id)->count());
            $this->assertSame(1, DB::table('reports')->where('reporter_id', $viewer->id)->count());

            $contender->table('posts')->where('id', $post->id)->update(['status' => 'unpublished']);
            $this->expectException(ModelNotFoundException::class);
            $interactions->save($viewer, $post->id, true);
        } finally {
            DB::disconnect('interaction_contender');
            DB::table('reports')->where('reporter_id', $viewer->id)->delete();
            User::whereKey([$author->id, $viewer->id])->delete();
        }
    }
}
