<?php

namespace Tests\Feature\Admin\Settings;

use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use App\Services\Admin\AdminSessionService;
use App\Services\Admin\PlatformSettings;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PlatformSettingsConcurrencyTest extends TestCase
{
    public function test_two_sessions_serialize_and_stale_writer_cannot_overwrite(): void
    {
        $primary = DB::connection();
        if ($primary->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent InnoDB connections.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['database.connections.settings_contender' => $primary->getConfig()]);
        $contender = DB::connection('settings_contender');
        $contender->statement('SET SESSION innodb_lock_wait_timeout=1');
        $this->assertNotSame($primary->getPdo(), $contender->getPdo());
        $keys = ['platform_settings.revision', 'dashboard.timezone'];
        $original = DB::table('system_settings')->whereIn('key', $keys)->get()->keyBy('key');
        $actor = Admin::factory()->create(['role' => 'super_admin'])->refresh();
        try {
            AdminTwoFactor::forceCreate(['admin_id' => $actor->id, 'encrypted_secret' => (new Google2FA)->generateSecretKey(),
                'confirmed_at' => now(), 'last_used_time_step' => 0, 'recovery_code_hashes' => []]);
            $service = app(PlatformSettings::class);
            $revision = $service->settings('dashboard.timezone')['revision'];
            $first = $this->request($actor, 'Europe/Paris', $revision);
            $second = $this->request($actor, 'Asia/Tokyo', $revision);
            $primary->transaction(function () use ($service, $first, $second, $revision) {
                $this->assertSame($revision + 1, $service->update($first, 'dashboard.timezone')['revision']);
                DB::setDefaultConnection('settings_contender');
                try {
                    $service->update($second, 'dashboard.timezone');
                    $this->fail('Competing write bypassed the revision lock.');
                } catch (QueryException $error) {
                    $this->assertSame(1205, $error->errorInfo[1]);
                } finally {
                    DB::setDefaultConnection('tests');
                }
            });
            try {
                $service->update($second, 'dashboard.timezone');
                $this->fail('A stale writer overwrote the committed value.');
            } catch (HttpException $error) {
                $this->assertSame(409, $error->getStatusCode());
            }
            $this->assertSame('Europe/Paris', $service->settings('dashboard.timezone')['effective_value']);
            $this->assertNotNull(DB::table('admin_sessions')->where('id', $second->session()->getId())->value('reauthenticated_at'));
            $this->assertSame(1, DB::table('audit_logs')->where('actor_id', $actor->id)->count());
        } finally {
            DB::table('audit_logs')->where('actor_id', $actor->id)->delete();
            DB::table('admin_sessions')->where('user_id', $actor->id)->delete();
            foreach ($keys as $key) {
                $query = DB::table('system_settings')->where('key', $key);
                if ($original->has($key)) {
                    $query->update((array) $original[$key]);
                } else {
                    $query->delete();
                }
            }
            $actor->delete();
            DB::purge('settings_contender');
        }
    }

    private function request(Admin $actor, string $timezone, int $revision): Request
    {
        $request = Request::create('/api/v1/admin/settings/dashboard.timezone', 'PATCH', ['value' => $timezone, 'expected_revision' => $revision]);
        $request->setUserResolver(fn () => $actor);
        $session = new Store('admin', new ArraySessionHandler(30));
        $session->put(['admin_auth_version' => $actor->auth_version, 'admin_authenticated_at' => now()->timestamp, 'admin_expires_at' => now()->addHours(8)->timestamp]);
        $request->setLaravelSession($session);
        DB::table('admin_sessions')->insert(['id' => $session->getId(), 'user_id' => $actor->id, 'payload' => '', 'last_activity' => now()->timestamp,
            'reauthenticated_at' => now()->timestamp] + AdminSessionService::metadata($session, $actor->id));

        return $request;
    }
}
