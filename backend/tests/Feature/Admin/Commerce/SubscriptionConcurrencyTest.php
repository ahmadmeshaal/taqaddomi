<?php

namespace Tests\Feature\Admin\Commerce;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use App\Models\Admin\SystemSetting;
use App\Models\Commerce\Plan;
use App\Models\Commerce\Subscription;
use App\Notifications\SubscriptionManagementNotification;
use App\Services\Admin\AdminSessionService;
use App\Services\Admin\CommerceManagementService;
use App\Services\Commerce\SubscriptionEntitlements;
use Database\Seeders\Core\PlanSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class SubscriptionConcurrencyTest extends TestCase
{
    public function test_actual_services_serialize_competing_grants_cancellation_extension_and_plan_deactivation(): void
    {
        $primary = DB::connection();
        if ($primary->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent MariaDB InnoDB connections for competing subscription grants, cancellation/extension and plan deactivation/grant contention.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        Notification::fake();
        config(['database.connections.subscription_contender' => $primary->getConfig()]);
        $second = DB::connection('subscription_contender');
        $second->statement('SET SESSION innodb_lock_wait_timeout=1');
        $this->assertNotSame($primary->getPdo(), $second->getPdo());
        $usersBefore = User::count();
        $adminsBefore = Admin::count();
        $eventsBefore = DB::table('security_events')->count();
        $planIdsBefore = Plan::pluck('id');
        $this->seed(PlanSeeder::class);
        $setting = SystemSetting::where('key', 'commerce.demo_enabled')->first();
        $settingOriginal = $setting?->getRawOriginal();
        if (! $setting) {
            $setting = SystemSetting::create(['key' => 'commerce.demo_enabled', 'value' => true]);
        }
        $plan = Plan::where('slug', 'premium-monthly')->firstOrFail();
        $planOriginal = $plan->getRawOriginal();
        $actor = Admin::factory()->create(['role' => 'super_admin'])->refresh();
        AdminTwoFactor::forceCreate(['admin_id' => $actor->id, 'encrypted_secret' => (new Google2FA)->generateSecretKey(),
            'confirmed_at' => now(), 'last_used_time_step' => 0, 'recovery_code_hashes' => []]);
        $users = User::factory()->count(3)->create();
        $service = app(CommerceManagementService::class);
        try {
            $input = ['user_id' => $users[0]->id, 'plan_id' => $plan->id];
            $first = $this->request($actor, $input, 'subscription-grant-race-001');
            $competing = $this->request($actor, $input);
            $subscription = null;
            $primary->transaction(function () use ($service, $first, $competing, &$subscription) {
                $subscription = $service->mutate($first, 'subscription', null, 'create');
                $this->waits(fn () => $service->mutate($competing, 'subscription', null, 'create'));
            });
            $this->conflict(fn () => $service->mutate($competing, 'subscription', null, 'create'));
            $this->assertSame(1, Subscription::where('user_id', $users[0]->id)->count());
            $this->assertNotNull(DB::table('admin_sessions')->where('id', $competing->session()->getId())->value('reauthenticated_at'));
            $retry = $this->request($actor, $input, 'subscription-grant-race-001');
            $this->assertSame($subscription['id'], $service->mutate($retry, 'subscription', null, 'create')['id']);
            Notification::assertSentToTimes($users[0], SubscriptionManagementNotification::class, 1);

            $secondSubscription = $service->mutate($this->request($actor, ['user_id' => $users[1]->id, 'plan_id' => $plan->id]), 'subscription', null, 'create');
            $cancel = $this->request($actor);
            $extend = $this->request($actor, ['duration_days' => 7]);
            $primary->transaction(function () use ($service, $cancel, $extend, $secondSubscription) {
                $service->mutate($cancel, 'subscription', $secondSubscription['id'], 'cancel');
                $this->waits(fn () => $service->mutate($extend, 'subscription', $secondSubscription['id'], 'extend'));
            });
            $this->conflict(fn () => $service->mutate($extend, 'subscription', $secondSubscription['id'], 'extend'));
            $cancelled = Subscription::findOrFail($secondSubscription['id']);
            $this->assertSame('cancelled', $cancelled->status);
            $this->assertSame($secondSubscription['ends_at'], $cancelled->ends_at->toIso8601String());
            $this->assertSame($secondSubscription['terms_snapshot'], $cancelled->terms_snapshot);
            Notification::assertSentToTimes($users[1], SubscriptionManagementNotification::class, 2);

            $deactivate = $this->request($actor);
            $grant = $this->request($actor, ['user_id' => $users[2]->id, 'plan_id' => $plan->id]);
            $primary->transaction(function () use ($service, $deactivate, $grant, $plan) {
                $service->mutate($deactivate, 'plan', $plan->id, 'deactivate');
                $this->waits(fn () => $service->mutate($grant, 'subscription', null, 'create'));
            });
            $this->conflict(fn () => $service->mutate($grant, 'subscription', null, 'create'));
            $this->assertSame(0, Subscription::where('user_id', $users[2]->id)->count());
            $this->assertSame('paid', app(SubscriptionEntitlements::class)->resolve($users[0])['resolution']);
            $this->assertSame(1, DB::table('audit_logs')->where('target_type', 'subscription')->where('target_id', $subscription['id'])->where('action', 'subscription.created')->count());
        } finally {
            DB::setDefaultConnection('tests');
            DB::table('content_moderation_requests')->where('admin_id', $actor->id)->delete();
            DB::table('audit_logs')->where('actor_id', $actor->id)->delete();
            DB::table('security_events')->where('admin_id', $actor->id)->orWhereIn('user_id', $users->pluck('id'))->delete();
            DB::table('admin_sessions')->where('user_id', $actor->id)->delete();
            Subscription::whereIn('user_id', $users->pluck('id'))->delete();
            User::whereIn('id', $users->pluck('id'))->delete();
            $actor->delete();
            DB::table('plans')->where('id', $plan->id)->update($planOriginal);
            DB::table('plans')->whereNotIn('id', $planIdsBefore)->delete();
            if ($settingOriginal === null) {
                $setting->delete();
            }
            $this->assertSame($usersBefore, User::count());
            $this->assertSame($adminsBefore, Admin::count());
            $this->assertSame($eventsBefore, DB::table('security_events')->count());
            DB::purge('subscription_contender');
        }
    }

    private function request(Admin $actor, array $input = [], ?string $key = null): Request
    {
        $request = Request::create('/api/v1/admin/subscriptions', 'POST', $input + ['reason' => 'Synthetic concurrent subscription decision.']);
        $request->setUserResolver(fn () => $actor);
        $session = new Store('admin', new ArraySessionHandler(30));
        $session->put(['admin_auth_version' => $actor->auth_version, 'admin_authenticated_at' => now()->timestamp, 'admin_expires_at' => now()->addHours(8)->timestamp]);
        $request->setLaravelSession($session);
        DB::table('admin_sessions')->insert(['id' => $session->getId(), 'user_id' => $actor->id, 'payload' => '', 'last_activity' => now()->timestamp,
            'reauthenticated_at' => now()->timestamp] + AdminSessionService::metadata($session, $actor->id));
        if ($key !== null) {
            $request->headers->set('Idempotency-Key', $key);
        }

        return $request;
    }

    private function waits(callable $operation): void
    {
        DB::setDefaultConnection('subscription_contender');
        try {
            $operation();
            $this->fail('Competing subscription mutation bypassed domain locks.');
        } catch (QueryException $error) {
            $this->assertSame(1205, $error->errorInfo[1]);
        } finally {
            DB::setDefaultConnection('tests');
        }
    }

    private function conflict(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Subscription mutation ignored committed conflicting state.');
        } catch (\Throwable $error) {
            $this->assertInstanceOf(HttpExceptionInterface::class, $error);
            $this->assertSame(409, $error->getStatusCode());
        }
    }
}
