<?php

namespace Tests\Feature\Admin\Appeals;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use App\Models\Moderation\AccountAppeal;
use App\Models\Moderation\ModerationAction;
use App\Services\Admin\AppealWorkflowService;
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

class AccountAppealConcurrencyTest extends TestCase
{
    public function test_claim_decision_and_direct_reversal_races_use_the_actual_services(): void
    {
        $primary = DB::connection();
        if ($primary->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent MariaDB InnoDB connections for appeal claims, competing decisions, and direct reversal contention.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        Notification::fake();
        config(['database.connections.appeal_contender' => $primary->getConfig()]);
        $contender = DB::connection('appeal_contender');
        $contender->statement('SET SESSION innodb_lock_wait_timeout=1');
        $this->assertNotSame($primary->getPdo(), $contender->getPdo());
        $actor = $this->actor();
        $other = $this->actor();
        $fixtures = array_map(fn () => $this->fixture($actor), range(1, 3));
        [$first, $firstAction] = $fixtures[0];
        [$second, $secondAction, $secondUser] = $fixtures[1];
        [$third, $thirdAction, $thirdUser] = $fixtures[2];
        $workflow = app(AppealWorkflowService::class);
        $moderation = app(UserModerationService::class);
        try {
            $primary->transaction(function () use ($workflow, $actor, $other, $first) {
                $workflow->apply($this->request($actor, 'claim'), $first->id, 'claim');
                $this->waits(fn () => $workflow->apply($this->request($other, 'claim'), $first->id, 'claim'));
            });
            $this->conflict(fn () => $workflow->apply($this->request($other, 'claim'), $first->id, 'claim'));
            $primary->transaction(function () use ($workflow, $actor, $first) {
                $workflow->apply($this->request($actor, 'approve', 'appeal-race-approval'), $first->id, 'approve');
                $this->waits(fn () => $workflow->apply($this->request($actor, 'reject'), $first->id, 'reject'));
                $this->waits(fn () => $workflow->apply($this->request($actor, 'approve', 'appeal-race-approval'), $first->id, 'approve'));
            });
            $this->conflict(fn () => $workflow->apply($this->request($actor, 'reject'), $first->id, 'reject'));
            $this->assertSame('approved', $workflow->apply($this->request($actor, 'approve', 'appeal-race-approval'), $first->id, 'approve')['status']);
            $workflow->apply($this->request($other, 'claim'), $second->id, 'claim');
            $primary->transaction(function () use ($moderation, $workflow, $actor, $other, $second, $secondAction, $secondUser) {
                $moderation->apply($this->request($actor, 'direct'), $secondUser, 'restore', ['reason' => 'Concurrent direct restoration fixture.', 'moderation_action_id' => $secondAction->id]);
                $this->waits(fn () => $workflow->apply($this->request($other, 'approve'), $second->id, 'approve'));
            });
            $this->conflict(fn () => $workflow->apply($this->request($other, 'approve'), $second->id, 'approve'));
            $this->assertSame('under_review', $second->fresh()->status);
            $workflow->apply($this->request($other, 'claim'), $third->id, 'claim');
            $primary->transaction(function () use ($moderation, $workflow, $actor, $other, $third, $thirdAction, $thirdUser) {
                $workflow->apply($this->request($other, 'approve'), $third->id, 'approve');
                $this->waits(fn () => $moderation->apply($this->request($actor, 'direct'), $thirdUser, 'restore',
                    ['reason' => 'Concurrent direct restoration fixture.', 'moderation_action_id' => $thirdAction->id]));
            });
            $this->conflict(fn () => $moderation->apply($this->request($actor, 'direct'), $thirdUser, 'restore',
                ['reason' => 'Concurrent direct restoration fixture.', 'moderation_action_id' => $thirdAction->id]));
            $this->assertSame('approved', $third->fresh()->status);
            $this->assertSame('revoked', $firstAction->fresh()->status);
            $this->assertSame(2, DB::table('audit_logs')->where('action', 'appeal.approved')->whereIn('target_id', [$first->id, $second->id, $third->id])->count());
            $this->assertSame(1, DB::table('audit_logs')->where('action', 'user.suspension_restored')->where('target_id', $thirdUser->id)->count());
        } finally {
            DB::setDefaultConnection('tests');
            $appealIds = array_map(fn ($fixture) => $fixture[0]->id, $fixtures);
            $userIds = array_map(fn ($fixture) => $fixture[2]->id, $fixtures);
            DB::table('account_appeals')->whereIn('id', $appealIds)->delete();
            DB::table('content_moderation_requests')->whereIn('admin_id', [$actor->id, $other->id])->delete();
            DB::table('audit_logs')->whereIn('actor_id', [$actor->id, $other->id])->delete();
            DB::table('security_events')->whereIn('user_id', $userIds)->delete();
            DB::table('moderation_actions')->whereIn('target_id', $userIds)->where('target_type', 'user')->delete();
            User::whereIn('id', $userIds)->delete();
            $actor->delete();
            $other->delete();
            DB::purge('appeal_contender');
        }
    }

    private function actor(): Admin
    {
        $actor = Admin::factory()->create()->refresh();
        AdminTwoFactor::forceCreate(['admin_id' => $actor->id, 'encrypted_secret' => (new Google2FA)->generateSecretKey(),
            'confirmed_at' => now(), 'last_used_time_step' => 0, 'recovery_code_hashes' => []]);

        return $actor;
    }

    private function fixture(Admin $issuer): array
    {
        $user = User::factory()->create(['account_status' => 'suspended']);
        $action = ModerationAction::forceCreate(['target_type' => 'user', 'target_id' => $user->id, 'action_type' => 'suspend_account',
            'admin_id' => $issuer->id, 'issuer_role' => 'admin', 'reason' => 'Synthetic concurrent appeal fixture.', 'status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addDays(3)]);
        $appeal = AccountAppeal::factory()->create(['user_id' => $user->id, 'moderation_action_id' => $action->id]);

        return [$appeal, $action, $user];
    }

    private function request(Admin $actor, string $operation, ?string $key = null): Request
    {
        $input = in_array($operation, ['approve', 'reject'], true) ? ['resolution' => 'Synthetic concurrent appeal decision.'] : [];
        $request = Request::create('/api/v1/admin/appeals', 'POST', $input);
        $request->setUserResolver(fn () => $actor);
        $session = new Store('admin', new ArraySessionHandler(30));
        $session->put('admin_auth_version', $actor->auth_version);
        $request->setLaravelSession($session);
        if ($key !== null) {
            $request->headers->set('Idempotency-Key', $key);
        }

        return $request;
    }

    private function waits(callable $operation): void
    {
        DB::setDefaultConnection('appeal_contender');
        try {
            $operation();
            $this->fail('Competing appeal operation bypassed the service locks.');
        } catch (QueryException $exception) {
            $this->assertSame(1205, $exception->errorInfo[1]);
        } finally {
            DB::setDefaultConnection('tests');
        }
    }

    private function conflict(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Competing operation ignored the committed result.');
        } catch (HttpResponseException $exception) {
            $this->assertSame(409, $exception->getResponse()->getStatusCode());
        } catch (\Throwable $exception) {
            $this->assertInstanceOf(HttpExceptionInterface::class, $exception);
            $this->assertSame(409, $exception->getStatusCode());
        }
    }
}
