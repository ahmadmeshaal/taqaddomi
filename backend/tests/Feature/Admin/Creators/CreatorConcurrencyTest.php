<?php

namespace Tests\Feature\Admin\Creators;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use App\Models\Creator\CreatorApplication;
use App\Models\Creator\CreatorProfile;
use App\Services\Admin\AdminSessionService;
use App\Services\Admin\CreatorManagementService;
use App\Services\Admin\UserModerationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class CreatorConcurrencyTest extends TestCase
{
    public function test_actual_services_serialize_approval_account_suspension_and_profile_revocation(): void
    {
        $primary = DB::connection();
        if ($primary->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent MariaDB InnoDB connections for creator approvals, account suspension, and restore/revoke contention.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        Notification::fake();
        config(['database.connections.creator_contender' => $primary->getConfig()]);
        $second = DB::connection('creator_contender');
        $second->statement('SET SESSION innodb_lock_wait_timeout=1');
        $this->assertNotSame($primary->getPdo(), $second->getPdo());
        $securityEventsBefore = DB::table('security_events')->count();
        $actor = Admin::factory()->create(['role' => 'super_admin'])->refresh();
        $moderator = Admin::factory()->create()->refresh();
        AdminTwoFactor::forceCreate(['admin_id' => $actor->id, 'encrypted_secret' => (new Google2FA)->generateSecretKey(), 'confirmed_at' => now(), 'last_used_time_step' => 0, 'recovery_code_hashes' => []]);
        $users = User::factory()->count(4)->create();
        $applications = $users->take(3)->map(fn ($user) => CreatorApplication::factory()->create(['user_id' => $user->id]));
        $profile = CreatorProfile::forceCreate(['user_id' => $users[3]->id, 'expertise' => 'Synthetic expertise', 'public_author_name' => 'Synthetic author', 'status' => 'suspended', 'approved_at' => now()]);
        $service = app(CreatorManagementService::class);
        try {
            foreach ($applications as $application) {
                $service->mutate($this->request($actor), 'creator_application', $application->id, 'review');
            }
            $primary->transaction(function () use ($actor, $service, $applications) {
                $service->mutate($this->request($actor, 'creator-race-approval'), 'creator_application', $applications[0]->id, 'approve');
                $this->waits(fn () => $service->mutate($this->request($actor), 'creator_application', $applications[0]->id, 'approve'));
                $this->waits(fn () => $service->mutate($this->request($actor), 'creator_application', $applications[0]->id, 'reject'));
            });
            $this->conflict(fn () => $service->mutate($this->request($actor), 'creator_application', $applications[0]->id, 'approve'));
            $this->conflict(fn () => $service->mutate($this->request($actor), 'creator_application', $applications[0]->id, 'reject'));
            $this->assertSame('approved', $service->mutate($this->request($actor, 'creator-race-approval'), 'creator_application', $applications[0]->id, 'approve')['status']);
            $this->assertSame(1, CreatorProfile::where('user_id', $applications[0]->user_id)->count());
            $primary->transaction(function () use ($actor, $moderator, $service, $applications) {
                $service->mutate($this->request($actor), 'creator_application', $applications[1]->id, 'approve');
                $this->waits(fn () => app(UserModerationService::class)->apply($this->request($moderator), $applications[1]->user, 'suspend', ['reason' => 'Synthetic account suspension race.', 'duration_days' => 3]));
            });
            $primary->transaction(function () use ($actor, $moderator, $service, $applications) {
                app(UserModerationService::class)->apply($this->request($moderator), $applications[2]->user, 'suspend', ['reason' => 'Synthetic account suspension race.', 'duration_days' => 3]);
                $this->waits(fn () => $service->mutate($this->request($actor), 'creator_application', $applications[2]->id, 'approve'));
            });
            $this->conflict(fn () => $service->mutate($this->request($actor), 'creator_application', $applications[2]->id, 'approve'));
            $proof = $this->request($actor, proof: true);
            $primary->transaction(function () use ($actor, $service, $profile, $proof) {
                $service->mutate($this->request($actor), 'creator_profile', $profile->id, 'restore');
                $this->waits(fn () => $service->mutate($proof, 'creator_profile', $profile->id, 'revoke'));
            });
            $service->mutate($proof, 'creator_profile', $profile->id, 'revoke');
            $this->conflict(fn () => $service->mutate($this->request($actor), 'creator_profile', $profile->id, 'restore'));
            $this->assertSame('revoked', $profile->fresh()->status);
            $this->assertSame(1, DB::table('audit_logs')->where('action', 'creator.revoked')->where('target_id', $profile->id)->count());
        } finally {
            DB::setDefaultConnection('tests');
            $ownerIds = $applications->pluck('user_id')->push($profile->user_id)->all();
            DB::table('content_moderation_requests')->whereIn('admin_id', [$actor->id, $moderator->id])->delete();
            DB::table('audit_logs')->whereIn('actor_id', [$actor->id, $moderator->id])->delete();
            DB::table('security_events')->whereIn('user_id', $ownerIds)->delete();
            DB::table('admin_sessions')->where('user_id', $actor->id)->delete();
            DB::table('moderation_actions')->where('target_type', 'user')->whereIn('target_id', $ownerIds)->delete();
            DB::table('creator_applications')->whereIn('user_id', $ownerIds)->delete();
            DB::table('creator_profiles')->whereIn('user_id', $ownerIds)->delete();
            User::whereIn('id', $ownerIds)->delete();
            $actor->delete();
            $moderator->delete();
            $this->assertSame($securityEventsBefore, DB::table('security_events')->count());
            DB::purge('creator_contender');
        }
    }

    private function request(Admin $actor, ?string $key = null, bool $proof = false): Request
    {
        $request = Request::create('/api/v1/admin/creators', 'POST', ['reason' => 'Synthetic concurrent creator decision.']);
        $request->setUserResolver(fn () => $actor);
        $session = new Store('admin', new ArraySessionHandler(30));
        $session->put(['admin_auth_version' => $actor->auth_version, 'admin_authenticated_at' => now()->timestamp, 'admin_expires_at' => now()->addHours(8)->timestamp]);
        $request->setLaravelSession($session);
        if ($key) {
            $request->headers->set('Idempotency-Key', $key);
        }
        if ($proof) {
            DB::table('admin_sessions')->insert(['id' => $session->getId(), 'user_id' => $actor->id, 'payload' => '', 'last_activity' => now()->timestamp,
                'reauthenticated_at' => now()->timestamp] + AdminSessionService::metadata($session, $actor->id));
        }

        return $request;
    }

    private function waits(callable $operation): void
    {
        DB::setDefaultConnection('creator_contender');
        try {
            $operation();
            $this->fail('Competing creator operation bypassed domain locks.');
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
            $this->fail('Competing creator operation ignored committed state.');
        } catch (HttpResponseException $error) {
            $this->assertSame(409, $error->getResponse()->getStatusCode());
        } catch (\Throwable $error) {
            $this->assertInstanceOf(HttpExceptionInterface::class, $error);
            $this->assertSame(409, $error->getStatusCode());
        }
    }
}
