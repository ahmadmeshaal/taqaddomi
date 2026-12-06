<?php

namespace Tests\Feature\Admin\AI;

use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use App\Models\Admin\SystemSetting;
use App\Services\Admin\AdminSessionService;
use App\Services\Admin\AiConfigurationService;
use App\Services\AI\AiConfiguration;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class AiConfigurationConcurrencyTest extends TestCase
{
    public function test_actual_configuration_service_serializes_updates_and_rejects_stale_cross_feature_revisions(): void
    {
        $primary = DB::connection();
        if ($primary->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent MariaDB InnoDB connections for serialized AI configuration updates, stale revisions and single-use proofs.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        Http::preventStrayRequests();
        config(['database.connections.ai_contender' => $primary->getConfig()]);
        $contender = DB::connection('ai_contender');
        $contender->statement('SET SESSION innodb_lock_wait_timeout=1');
        $this->assertNotSame($primary->getPdo(), $contender->getPdo());
        $keys = [...array_values(AiConfiguration::KEYS), AiConfiguration::REVISION,
            ...array_map(fn ($feature) => app(AiConfiguration::class)->featureKey($feature), array_keys(AiConfiguration::FEATURES))];
        $original = SystemSetting::whereIn('key', $keys)->get()->mapWithKeys(fn ($row) => [$row->key => $row->getRawOriginal()])->all();
        $settingsBefore = SystemSetting::count();
        $adminsBefore = Admin::count();
        $before = app(AiConfiguration::class)->read();
        $revision = $before['revision'];
        $actor = Admin::factory()->create(['role' => 'super_admin'])->refresh();
        AdminTwoFactor::forceCreate(['admin_id' => $actor->id, 'encrypted_secret' => (new Google2FA)->generateSecretKey(),
            'confirmed_at' => now(), 'last_used_time_step' => 0, 'recovery_code_hashes' => []]);
        $first = $this->request($actor, ['timeout_seconds' => 30, 'expected_revision' => $revision]);
        $second = $this->request($actor, ['timeout_seconds' => 45, 'expected_revision' => $revision]);
        $service = app(AiConfigurationService::class);
        try {
            $primary->transaction(function () use ($service, $first, $second) {
                $service->mutate($first);
                DB::setDefaultConnection('ai_contender');
                try {
                    $service->mutate($second);
                    $this->fail('Competing configuration update bypassed transaction locks.');
                } catch (QueryException $error) {
                    $this->assertSame(1205, $error->errorInfo[1]);
                } finally {
                    DB::setDefaultConnection('tests');
                }
            });
            $this->conflict(fn () => $service->mutate($second));
            $this->assertSame(30, app(AiConfiguration::class)->read()['settings']['timeout_seconds']);
            $this->assertNotNull(DB::table('admin_sessions')->where('id', $second->session()->getId())->value('reauthenticated_at'));
            $second->merge(['expected_revision' => $revision + 1]);
            $this->assertSame($revision + 2, $service->mutate($second)['revision']);
            $this->assertNull(DB::table('admin_sessions')->where('id', $second->session()->getId())->value('reauthenticated_at'));
            $feature = $this->request($actor, ['enabled' => true, 'expected_revision' => $revision + 2]);
            $service->mutate($feature, 'progress_analysis');
            $stale = $this->request($actor, ['retry_attempts' => 1, 'expected_revision' => $revision + 2]);
            $this->conflict(fn () => $service->mutate($stale));
            $stale->merge(['expected_revision' => $revision + 3]);
            $after = $service->mutate($stale);
            $this->assertSame(45, $after['settings']['timeout_seconds']);
            $this->assertSame(1, $after['settings']['retry_attempts']);
            $this->assertTrue($after['features']['progress_analysis']['enabled']);
            $this->assertSame($revision + 4, $after['revision']);
            $this->assertSame(4, DB::table('audit_logs')->where('actor_id', $actor->id)->where('target_type', 'ai_configuration')->count());
            Http::assertNothingSent();
        } finally {
            DB::setDefaultConnection('tests');
            DB::table('content_moderation_requests')->where('admin_id', $actor->id)->delete();
            DB::table('audit_logs')->where('actor_id', $actor->id)->delete();
            DB::table('security_events')->where('admin_id', $actor->id)->delete();
            DB::table('admin_sessions')->where('user_id', $actor->id)->delete();
            foreach ($keys as $key) {
                if (isset($original[$key])) {
                    DB::table('system_settings')->where('key', $key)->update($original[$key]);
                } else {
                    DB::table('system_settings')->where('key', $key)->delete();
                }
            }
            $actor->delete();
            $this->assertSame($before, app(AiConfiguration::class)->read());
            $this->assertSame($settingsBefore, SystemSetting::count());
            $this->assertSame($adminsBefore, Admin::count());
            DB::purge('ai_contender');
        }
    }

    private function request(Admin $actor, array $input): Request
    {
        $request = Request::create('/api/v1/admin/ai/settings', 'PATCH', $input + ['reason' => 'Synthetic concurrent AI configuration change.']);
        $request->setUserResolver(fn () => $actor);
        $session = new Store('admin', new ArraySessionHandler(30));
        $session->put(['admin_auth_version' => $actor->auth_version, 'admin_authenticated_at' => now()->timestamp, 'admin_expires_at' => now()->addHours(8)->timestamp]);
        $request->setLaravelSession($session);
        DB::table('admin_sessions')->insert(['id' => $session->getId(), 'user_id' => $actor->id, 'payload' => '', 'last_activity' => now()->timestamp,
            'reauthenticated_at' => now()->timestamp] + AdminSessionService::metadata($session, $actor->id));

        return $request;
    }

    private function conflict(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Configuration update accepted a stale revision.');
        } catch (\Throwable $error) {
            $this->assertInstanceOf(HttpExceptionInterface::class, $error);
            $this->assertSame(409, $error->getStatusCode());
        }
    }
}
