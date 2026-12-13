<?php

namespace Tests\Feature\Admin\Reports;

use App\Http\Controllers\Admin\ReportManagementController;
use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use App\Models\Moderation\Report;
use App\Models\Social\Post;
use App\Services\Admin\ContentModerationService;
use App\Services\Admin\ReportModerationDispatcher;
use App\Services\Admin\ReportWorkflowService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ReportConcurrencyTest extends TestCase
{
    public function test_actual_workflows_serialize_claim_assignment_evidence_actions_and_closure(): void
    {
        $primary = DB::connection();
        if ($primary->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent InnoDB connections executing report workflows, evidence, and moderation lock contention.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        Notification::fake();
        config(['database.connections.report_contender' => $primary->getConfig()]);
        $second = DB::connection('report_contender');
        $second->statement('SET SESSION innodb_lock_wait_timeout=1');
        $this->assertNotSame($primary->getPdo(), $second->getPdo());
        $actor = $this->reviewer();
        $other = $this->reviewer();
        $super = $this->reviewer(['role' => 'super_admin']);
        $owner = User::factory()->create(['date_of_birth' => '1990-01-01', 'account_visibility' => 'public', 'account_status' => 'active']);
        $post = Post::factory()->published()->create(['user_id' => $owner->id]);
        $case = Report::factory()->create(['reporter_id' => $owner->id, 'reportable_type' => 'post', 'reportable_id' => $post->id]);
        $escalation = Report::factory()->create(['reporter_id' => $owner->id, 'reportable_type' => 'post', 'reportable_id' => $post->id]);
        $workflow = app(ReportWorkflowService::class);
        $controller = app(ReportManagementController::class);
        $dispatcher = app(ReportModerationDispatcher::class);
        try {
            $primary->transaction(function () use ($workflow, $actor, $other, $case) {
                $workflow->apply($this->request($actor), $case->id, 'claim');
                $this->waits(fn () => $workflow->apply($this->request($other), $case->id, 'claim'));
            });
            try {
                $workflow->apply($this->request($other), $case->id, 'claim');
                $this->fail('A committed claim was overwritten.');
            } catch (HttpException $e) {
                $this->assertSame(409, $e->getStatusCode());
            }
            $primary->transaction(function () use ($controller, $workflow, $actor, $other, $super, $case) {
                $controller->evidence($this->request($actor, [], 'GET'), $case->id);
                $this->waits(fn () => $workflow->apply($this->request($super, ['admin_id' => $other->id]), $case->id, 'assign'));
            });
            $primary->transaction(function () use ($controller, $workflow, $actor, $other, $super, $case) {
                $workflow->apply($this->request($super, ['admin_id' => $other->id]), $case->id, 'assign');
                $this->waits(fn () => $controller->evidence($this->request($actor, [], 'GET'), $case->id));
            });
            try {
                $controller->evidence($this->request($actor, [], 'GET'), $case->id);
                $this->fail('Old reviewer retained evidence authority.');
            } catch (HttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
            $input = ['action_type' => 'restrict_content'];
            $action = $primary->transaction(function () use ($dispatcher, $other, $actor, $case, $post, $input) {
                $result = $dispatcher->apply($this->request($other, $input, key: 'concurrent-report-action'), $case->id);
                $this->waits(fn () => app(ContentModerationService::class)->apply($this->request($actor), 'post', $post->id, 'restrict'));
                $this->waits(fn () => $dispatcher->apply($this->request($other, $input, key: 'concurrent-report-action'), $case->id));

                return $result['moderation_action_id'];
            });
            $this->assertSame($action, $dispatcher->apply($this->request($other, $input, key: 'concurrent-report-action'), $case->id)['moderation_action_id']);
            $primary->transaction(function () use ($workflow, $dispatcher, $other, $case, $input) {
                $workflow->apply($this->request($other, ['resolution_notes' => 'Concurrent resolution fixture.']), $case->id, 'resolve');
                $this->waits(fn () => $dispatcher->apply($this->request($other, $input), $case->id));
                $this->waits(fn () => $workflow->apply($this->request($other), $case->id, 'escalate'));
                $this->waits(fn () => $workflow->apply($this->request($other, ['resolution_notes' => 'Concurrent resolution fixture.']), $case->id, 'resolve'));
            });
            try {
                $dispatcher->apply($this->request($other, $input), $case->id);
                $this->fail('Closed report accepted another action.');
            } catch (HttpException $e) {
                $this->assertSame(409, $e->getStatusCode());
            }
            $this->assertSame(1, DB::table('moderation_actions')->where('report_id', $case->id)->count());
            $this->assertSame(1, DB::table('audit_logs')->where('target_type', 'report')->where('target_id', $case->id)->where('action', 'report.resolve')->count());
            $this->assertSame(1, DB::table('audit_logs')->where('target_type', 'report')->where('target_id', $case->id)->where('action', 'report.moderation_action_applied')->count());
            $workflow->apply($this->request($actor), $escalation->id, 'claim');
            $primary->transaction(function () use ($workflow, $actor, $escalation) {
                $workflow->apply($this->request($actor), $escalation->id, 'escalate');
                $this->waits(fn () => $workflow->apply($this->request($actor), $escalation->id, 'escalate'));
            });
            $this->assertSame(1, DB::table('audit_logs')->where('target_type', 'report')->where('target_id', $escalation->id)->where('action', 'report.escalate')->count());
            $this->assertNull($escalation->fresh()->assigned_to_admin_id);
        } finally {
            DB::setDefaultConnection('tests');
            DB::table('moderation_actions')->where('report_id', $case->id)->delete();
            DB::table('content_moderation_requests')->whereIn('admin_id', [$actor->id, $other->id, $super->id])->delete();
            DB::table('audit_logs')->whereIn('actor_id', [$actor->id, $other->id, $super->id])->delete();
            $case->delete();
            $escalation->delete();
            $owner->delete();
            $actor->delete();
            $other->delete();
            $super->delete();
            DB::purge('report_contender');
        }
    }

    private function reviewer(array $attributes = []): Admin
    {
        $actor = Admin::factory()->create($attributes)->refresh();
        AdminTwoFactor::forceCreate(['admin_id' => $actor->id, 'encrypted_secret' => (new Google2FA)->generateSecretKey(),
            'confirmed_at' => now(), 'last_used_time_step' => 0, 'recovery_code_hashes' => []]);

        return $actor;
    }

    private function request(Admin $actor, array $input = [], string $method = 'POST', ?string $key = null): Request
    {
        $request = Request::create('/api/v1/admin/reports', $method, $method === 'GET' ? [] : $input + (isset($input['resolution_notes']) ? [] : ['reason' => 'Concurrent report workflow fixture.']));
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
        DB::setDefaultConnection('report_contender');
        try {
            $operation();
            $this->fail('Competing operation bypassed workflow locks.');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            DB::setDefaultConnection('tests');
        }
    }
}
