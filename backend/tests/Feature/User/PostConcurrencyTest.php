<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Social\Post;
use App\Services\Social\PublishPosts;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class PostConcurrencyTest extends TestCase
{
    public function test_audience_rollback_unpublishes_follower_posts_before_dropping_visibility(): void
    {
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $author = User::factory()->create();
        $public = Post::factory()->published()->create(['user_id' => $author->id]);
        $followers = Post::factory()->published()->create(['user_id' => $author->id, 'visibility' => 'followers']);
        $migration = require database_path('migrations/2026_12_27_000001_add_post_request_identity.php');

        try {
            $migration->down();
            $this->assertFalse(Schema::hasColumn('posts', 'visibility'));
            $this->assertDatabaseHas('posts', ['id' => $public->id, 'status' => 'published']);
            $this->assertDatabaseHas('posts', ['id' => $followers->id, 'status' => 'unpublished']);
            $this->assertNotNull(DB::table('posts')->where('id', $followers->id)->value('unpublished_at'));
        } finally {
            if (! Schema::hasColumn('posts', 'visibility')) {
                $migration->up();
            }
            $author->delete();
        }
    }

    public function test_post_creation_locks_author_before_replaying_the_same_submission(): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires isolated MariaDB with concurrent InnoDB connections.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $author = User::factory()->create(['date_of_birth' => '1990-01-01', 'email_verified_at' => now(), 'account_visibility' => 'public']);
        $data = ['visibility' => 'public', 'content' => 'One submission', 'request_id' => (string) Str::uuid()];
        config(['database.connections.post_contender' => DB::connection()->getConfig()]);
        $contender = DB::connection('post_contender');
        $contender->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $blocked = false;
        DB::listen(function ($event) use ($author, $contender, &$blocked) {
            if ($blocked || $event->connectionName !== 'tests' || ! str_contains(strtolower($event->sql), 'for update')
                || ! str_contains($event->sql, 'users')) {
                return;
            }
            try {
                $contender->table('users')->where('id', $author->id)->update(['account_visibility' => 'private']);
                $this->fail('The account changed visibility while the publisher owned the lock.');
            } catch (QueryException $error) {
                $this->assertSame(1205, $error->errorInfo[1]);
                $blocked = true;
            }
        });

        try {
            $posts = app(PublishPosts::class);
            $first = $posts->save($author, $data);
            $retry = $posts->save($author, $data);
            $this->assertTrue($blocked);
            $this->assertSame($first->id, $retry->id);
            $this->assertSame(1, Post::where('user_id', $author->id)->count());
        } finally {
            DB::disconnect('post_contender');
            $author->delete();
        }
    }
}
