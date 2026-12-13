<?php

namespace Tests\Feature\Admin\Tracking;

use App\Models\Account\User;
use App\Models\Admin\Admin;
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

class ContentModerationConcurrencyTest extends TestCase
{
    public function test_application_serializes_restrictions_restoration_and_parent_child_actions(): void
    {
        $primary = DB::connection();
        if ($primary->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent InnoDB connections running content moderation service transactions.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        Notification::fake();
        config(['database.connections.content_contender' => $primary->getConfig()]);
        $second = DB::connection('content_contender');
        $second->statement('SET SESSION innodb_lock_wait_timeout=1');
        $this->assertNotSame($primary->getPdo(), $second->getPdo());
        $actor = Admin::factory()->create()->refresh();
        $other = Admin::factory()->create()->refresh();
        $user = User::factory()->create(['date_of_birth' => '1990-01-01', 'account_visibility' => 'public', 'account_status' => 'active']);
        $tracker = Tracker::factory()->create(['user_id' => $user->id, 'visibility' => 'shared']);
        $entry = Entry::factory()->create(['tracker_id' => $tracker->id, 'visibility' => 'shared']);
        $service = app(ContentModerationService::class);
        try {
            $primary->transaction(function () use ($service, $actor, $other, $tracker) {
                $service->apply($this->request($actor), 'tracker', $tracker->id, 'restrict');
                $this->waits(fn () => $service->apply($this->request($other), 'tracker', $tracker->id, 'restrict'));
            });
            $primary->transaction(function () use ($service, $actor, $other, $entry) {
                $result = $service->apply($this->request($actor), 'entry', $entry->id, 'restrict');
                $this->waits(fn () => $service->apply($this->request($other), 'entry', $entry->id, 'restrict'));
                $this->assertTrue($result['restricted']);
            });
            $action = DB::table('moderation_actions')->where('target_type', 'entry')->where('target_id', $entry->id)->first();
            $primary->transaction(function () use ($service, $actor, $other, $entry, $tracker, $action) {
                $result = $service->apply($this->request($actor, $action->id), 'entry', $entry->id, 'restore');
                $this->assertTrue($result['restricted']);
                $this->waits(fn () => $service->apply($this->request($other, $action->id), 'entry', $entry->id, 'restore'));
                $this->waits(fn () => $service->apply($this->request($other), 'tracker', $tracker->id, 'restrict'));
            });
            $this->assertSame(2, DB::table('moderation_actions')->whereIn('target_type', ['tracker', 'entry'])->whereIn('target_id', [$tracker->id, $entry->id])->count());
        } finally {
            DB::setDefaultConnection('tests');
            DB::table('moderation_actions')->where('admin_id', $actor->id)->delete();
            DB::table('audit_logs')->where('actor_id', $actor->id)->delete();
            $user->delete();
            $actor->delete();
            $other->delete();
            DB::purge('content_contender');
        }
    }

    private function request(Admin $actor, ?int $action = null): Request
    {
        $request = Request::create('/api/v1/admin/content', 'POST', ['reason' => 'Concurrent content moderation fixture.'] + ($action ? ['moderation_action_id' => $action] : []));
        $request->setUserResolver(fn () => $actor);
        $session = new Store('admin', new ArraySessionHandler(30));
        $session->put('admin_auth_version', $actor->auth_version);
        $request->setLaravelSession($session);

        return $request;
    }

    private function waits(callable $operation): void
    {
        DB::setDefaultConnection('content_contender');
        try {
            $operation();
            $this->fail('Contending action bypassed application locks.');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            DB::setDefaultConnection('tests');
        }
    }
}
