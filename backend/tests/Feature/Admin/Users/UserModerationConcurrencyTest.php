<?php

namespace Tests\Feature\Admin\Users;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Services\Admin\AdminSessionService;
use App\Services\Admin\UserModerationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UserModerationConcurrencyTest extends TestCase
{
    public function test_innodb_serializes_duplicate_suspension_ban_and_restoration_across_connections(): void
    {
        $primary = DB::connection();
        if ($primary->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent MariaDB InnoDB connections contending on the user account row.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        Notification::fake();
        $this->freezeTime();
        config(['database.connections.user_contender' => array_replace($primary->getConfig(), ['name' => 'user_contender'])]);
        $second = DB::connection('user_contender');
        $second->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $this->assertNotSame($primary->getPdo(), $second->getPdo());

        $firstAdmin = Admin::factory()->create()->refresh();
        $secondAdmin = Admin::factory()->create()->refresh();
        $super = Admin::factory()->create(['role' => 'super_admin'])->refresh();
        $target = User::factory()->create()->refresh();
        $expiring = User::factory()->create()->refresh();
        $first = $this->request($firstAdmin);
        $other = $this->request($secondAdmin);
        $permanent = $this->request($super);
        $moderation = app(UserModerationService::class);
        $reason = ['reason' => 'Concurrent fixture moderation reason.'];
        DB::table('admin_sessions')->insert(AdminSessionService::metadata($permanent->session(), $super->id) + [
            'id' => $permanent->session()->getId(), 'user_id' => $super->id, 'payload' => '',
            'last_activity' => now()->timestamp, 'reauthenticated_at' => now()->timestamp,
        ]);

        try {
            $temporary = $primary->transaction(function () use ($moderation, $first, $other, $permanent, $target, $reason) {
                $action = $moderation->apply($first, $target, 'suspend', $reason + ['duration_days' => 1]);
                $this->lockTimeout(fn () => $moderation->apply($other, $target, 'suspend', $reason + ['duration_days' => 7]));
                $this->lockTimeout(fn () => $moderation->apply($permanent, $target, 'ban', $reason));

                return $action['data']['moderation_action_id'];
            });
            $this->conflict(fn () => $this->onContender(fn () => $moderation->apply($other, $target, 'suspend', $reason + ['duration_days' => 3])));
            $ban = $this->onContender(fn () => $moderation->apply($permanent, $target, 'ban', $reason));
            $this->assertSame('banned', $ban['data']['account_status']);
            $this->assertDatabaseHas('moderation_actions', ['id' => $temporary, 'status' => 'active']);

            $restore = $reason + ['moderation_action_id' => $temporary];
            $primary->transaction(function () use ($moderation, $first, $other, $target, $restore) {
                $response = $moderation->apply($first, $target, 'restore', $restore);
                $this->assertSame('banned', $response['data']['account_status']);
                $this->lockTimeout(fn () => $moderation->apply($other, $target, 'restore', $restore));
            });
            $this->conflict(fn () => $this->onContender(fn () => $moderation->apply($other, $target, 'restore', $restore)));
            $this->assertSame('banned', $target->refresh()->account_status);
            $this->assertSame(2, DB::table('moderation_actions')->where('target_type', 'user')->where('target_id', $target->id)->count());
            $this->assertSame(3, DB::table('audit_logs')->where('target_type', 'user')->where('target_id', $target->id)->count());

            $timed = $moderation->apply($first, $expiring, 'suspend', $reason + ['duration_days' => 1])['data']['moderation_action_id'];
            $this->travel(1)->days();
            $primary->transaction(function () use ($expiring, $moderation, $first, $timed, $reason) {
                User::query()->lockForUpdate()->findOrFail($expiring->id);
                $this->lockTimeout(fn () => $moderation->expireSuspensions());
                $this->conflict(fn () => $moderation->apply($first, $expiring, 'restore', $reason + ['moderation_action_id' => $timed]));
            });
            $this->assertSame(1, $this->onContender(fn () => $moderation->expireSuspensions()));
            $this->assertSame(0, $moderation->expireSuspensions());
            $this->assertSame('active', $expiring->refresh()->account_status);
        } finally {
            $ids = [$target->id, $expiring->id];
            DB::table('audit_logs')->where('target_type', 'user')->whereIn('target_id', $ids)->delete();
            DB::table('security_events')->whereIn('user_id', $ids)->delete();
            DB::table('moderation_actions')->where('target_type', 'user')->whereIn('target_id', $ids)->delete();
            $target->delete();
            $expiring->delete();
            $firstAdmin->delete();
            $secondAdmin->delete();
            // The database enforces one Super Admin and the fixture belongs only to this test.
            DB::table('admins')->where('id', $super->id)->delete();
            DB::purge('user_contender');
        }
    }

    private function request(Admin $actor): Request
    {
        $request = Request::create('/api/v1/admin/users/test', 'POST');
        $request->setUserResolver(fn () => $actor);
        $session = new Store('taqaddomi_admin_session', new ArraySessionHandler(30));
        $session->put(['admin_auth_version' => $actor->auth_version, 'admin_authenticated_at' => now()->timestamp,
            'admin_expires_at' => now()->addHours(8)->timestamp]);
        $request->setLaravelSession($session);

        return $request;
    }

    private function onContender(callable $operation): mixed
    {
        DB::setDefaultConnection('user_contender');
        try {
            return $operation();
        } finally {
            DB::setDefaultConnection('tests');
        }
    }

    private function lockTimeout(callable $operation): void
    {
        try {
            $this->onContender($operation);
            $this->fail('The competing action did not wait for the user account lock.');
        } catch (QueryException $exception) {
            $this->assertSame(1205, $exception->errorInfo[1]);
        }
    }

    private function conflict(callable $operation): void
    {
        try {
            $operation();
            $this->fail('The competing action duplicated a committed restriction change.');
        } catch (HttpResponseException $exception) {
            $this->assertSame(409, $exception->getResponse()->getStatusCode());
        }
    }
}
