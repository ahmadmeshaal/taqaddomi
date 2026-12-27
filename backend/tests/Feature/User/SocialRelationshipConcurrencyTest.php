<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Models\Social\UserFollow;
use App\Services\Account\SocialBlocks;
use App\Services\Account\UserRelationships;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class SocialRelationshipConcurrencyTest extends TestCase
{
    public function test_pair_lock_serializes_follow_and_block_on_independent_connections(): void
    {
        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires isolated MariaDB with InnoDB row locks.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        [$first, $second] = User::factory()->count(2)->create([
            'date_of_birth' => '1990-01-01', 'email_verified_at' => now(), 'account_visibility' => 'public',
        ])->all();
        config(['database.connections.social_contender' => DB::connection()->getConfig()]);
        $contender = DB::connection('social_contender');
        $contender->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $attempted = false;

        DB::listen(function ($event) use ($contender, $first, $second, &$attempted) {
            if ($attempted || $event->connectionName !== 'tests' || ! str_contains(strtolower($event->sql), 'for update')
                || ! str_contains($event->sql, 'users')) {
                return;
            }
            $attempted = true;
            foreach ([$first, $second] as $user) {
                try {
                    $contender->transaction(fn () => $contender->table('users')->where('id', $user->id)->lockForUpdate()->first());
                    $this->fail('The competing transaction acquired an account row before the relationship mutation committed.');
                } catch (QueryException $exception) {
                    $this->assertSame(1205, $exception->errorInfo[1]);
                }
            }
        });

        try {
            $relationships = app(UserRelationships::class);
            $relationships->change($second, $first->id, 'follow');
            $this->assertTrue($attempted);
            $relationships->change($second, $first->id, 'follow');
            $this->assertSame(1, UserFollow::where('follower_id', $second->id)->count());
            app(SocialBlocks::class)->change($first, $second->id, true);
            $this->assertNull($relationships->state($second, $first));
            $this->expectException(NotFoundHttpException::class);
            $relationships->change($second, $first->id, 'follow');
        } finally {
            DB::disconnect('social_contender');
            User::whereKey([$first->id, $second->id])->delete();
        }
    }
}
