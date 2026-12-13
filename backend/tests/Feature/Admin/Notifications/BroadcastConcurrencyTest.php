<?php

namespace Tests\Feature\Admin\Notifications;

use App\Jobs\ProcessAdminBroadcast;
use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Services\Admin\BroadcastAudience;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BroadcastConcurrencyTest extends TestCase
{
    public function test_real_delivery_waits_for_cancellation_lock_and_then_exits_without_delivery(): void
    {
        $primary = DB::connection();
        if ($primary->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent MariaDB InnoDB connections for cancellation and delivery serialization.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['database.connections.broadcast_contender' => $primary->getConfig()]);
        $contender = DB::connection('broadcast_contender');
        $contender->statement('SET SESSION innodb_lock_wait_timeout=1');
        $this->assertNotSame($primary->getPdo(), $contender->getPdo());
        $actor = Admin::factory()->create(['role' => 'super_admin']);
        $user = User::factory()->create();
        $id = DB::table('admin_broadcasts')->insertGetId(['actor_id' => $actor->id, 'audience' => 'adult_users',
            'title' => 'Service notice', 'body' => 'A scheduled service notice for members.', 'status' => 'pending',
            'audience_count' => 1, 'idempotency_hash' => str_repeat('a', 64), 'request_hash' => str_repeat('b', 64),
            'created_at' => now(), 'updated_at' => now()]);
        try {
            $primary->transaction(function () use ($id) {
                DB::table('admin_broadcasts')->where('id', $id)->lockForUpdate()->first();
                DB::setDefaultConnection('broadcast_contender');
                try {
                    (new ProcessAdminBroadcast($id))->handle(app(BroadcastAudience::class));
                    $this->fail('Delivery bypassed the broadcast lock.');
                } catch (QueryException $error) {
                    $this->assertSame(1205, $error->errorInfo[1]);
                } finally {
                    DB::setDefaultConnection('tests');
                }
                DB::table('admin_broadcasts')->where('id', $id)->update(['status' => 'cancelled']);
            });
            (new ProcessAdminBroadcast($id))->handle(app(BroadcastAudience::class));
            $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $user->id)->count());
            $this->assertSame(0, DB::table('admin_broadcast_deliveries')->where('broadcast_id', $id)->count());
        } finally {
            DB::setDefaultConnection('tests');
            DB::table('admin_broadcast_deliveries')->where('broadcast_id', $id)->delete();
            DB::table('admin_broadcasts')->where('id', $id)->delete();
            DB::table('security_events')->where('admin_id', $actor->id)->delete();
            $user->delete();
            $actor->delete();
            DB::purge('broadcast_contender');
        }
    }
}
