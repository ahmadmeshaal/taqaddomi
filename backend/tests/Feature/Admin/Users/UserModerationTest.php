<?php

namespace Tests\Feature\Admin\Users;

use App\Models\Account\User;
use App\Models\Admin\AuditLog;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Tracking\Tracker;
use App\Services\Account\AccountAccess;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class UserModerationTest extends AdminAuthTestCase
{
    private const REASON = 'Repeated violation of community guidelines.';

    public function test_warning_is_idempotent_and_only_accepts_a_related_report(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($actor, $codes[0]);
        $target = User::factory()->create();
        $reporter = User::factory()->create();
        $tracker = Tracker::factory()->create(['user_id' => $target->id]);
        $related = Report::factory()->create(['reporter_id' => $reporter->id, 'reportable_type' => 'tracker',
            'reportable_id' => $tracker->id, 'status' => 'under_review', 'assigned_to_admin_id' => $actor->id, 'evidence' => ['note' => 'private-evidence-sentinel']]);
        $unrelated = Report::factory()->create(['reporter_id' => $reporter->id, 'reportable_id' => $reporter->id]);

        $this->apply($target, 'warn', $session, ['reason' => '  '])->assertUnprocessable();
        $this->apply($target, 'warn', $session, ['admin_id' => 999])->assertUnprocessable();
        $this->apply($target, 'warn', $session, ['report_id' => $unrelated->id])->assertUnprocessable()->assertJsonValidationErrors('report_id');
        $first = $this->apply($target, 'warn', $session, ['report_id' => $related->id], 'warning-retry-1')->assertOk()
            ->assertJsonPath('data.account_status', 'active');
        $action = $first->json('data.moderation_action_id');
        $this->apply($target, 'warn', $session, ['report_id' => $related->id], 'warning-retry-1')->assertOk()
            ->assertJsonPath('data.moderation_action_id', $action);
        $this->apply($target, 'warn', $session, ['reason' => 'A different accepted reason.'], 'warning-retry-1')->assertConflict();
        $this->assertDatabaseCount('moderation_actions', 1);
        $this->assertDatabaseHas('moderation_actions', ['id' => $action, 'report_id' => $related->id, 'admin_id' => $actor->id]);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $actor->id, 'target_id' => $target->id, 'action' => 'user.warning_issued']);
        $this->assertSame('under_review', $related->refresh()->status);
        $this->assertSame(1, $target->notifications()->where('type', 'user.warning_issued')->count());
        $history = $this->adminRequest('GET', 'users/'.$target->id.'/moderation-history?action_type=warning&per_page=1', $session)
            ->assertOk()->assertJsonPath('data.items.0.id', $action)->assertJsonPath('data.items.0.report_id', $related->id)
            ->assertJsonPath('data.pagination.total', 1);
        $this->assertStringNotContainsString('private-evidence-sentinel', $history->getContent());
        $this->assertStringNotContainsString($reporter->email, $history->getContent());
    }

    public function test_suspend_revokes_only_target_credentials_and_restore_retains_history(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($actor, $codes[0]);
        $target = User::factory()->create(['remember_token' => 'old-remember-fixture'])->refresh();
        $other = User::factory()->create();
        $token = PersonalAccessToken::forceCreate(['tokenable_id' => $target->id, 'tokenable_type' => 'user',
            'name' => 'test-fixture', 'token' => hash('sha256', 'fixture-target'), 'abilities' => ['*']]);
        $otherToken = PersonalAccessToken::forceCreate(['tokenable_id' => $other->id, 'tokenable_type' => User::class,
            'name' => 'test-fixture', 'token' => hash('sha256', 'fixture-unrelated'), 'abilities' => ['*']]);
        Route::middleware('web')->get('/test/web-login/{user}', function (User $user) {
            Auth::guard('web')->login($user);

            return response()->noContent();
        });
        Route::middleware(['web', 'user.access'])->get('/test/protected', fn () => response()->noContent());
        $web = $this->get('/test/web-login/'.$target->id)->assertNoContent()->getCookie(config('session.cookie'));
        $otherSession = $this->get('/test/web-login/'.$other->id)->assertNoContent()->getCookie(config('session.cookie'));
        $oldPayload = DB::table('sessions')->where('id', $web->getValue())->first();

        $this->apply($target, 'suspend', $session, ['duration_days' => 31])->assertUnprocessable();
        $action = $this->apply($target, 'suspend', $session, ['duration_days' => 7], 'suspend-retry-1')->assertOk()
            ->assertJsonPath('data.account_status', 'suspended')->assertJsonPath('data.suspended_until', now()->addDays(7)->utc()->toIso8601String())
            ->json('data.moderation_action_id');
        $this->apply($target, 'suspend', $session, ['duration_days' => 7])->assertConflict();
        $this->assertDatabaseMissing('sessions', ['id' => $web->getValue()]);
        $this->assertDatabaseHas('sessions', ['id' => $otherSession->getValue()]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $otherToken->id]);
        $this->assertNull($target->refresh()->remember_token);
        $this->assertSame(2, $target->auth_version);

        $this->apply($other, 'restore', $session, ['moderation_action_id' => $action])->assertNotFound();
        $this->apply($target, 'restore', $session, ['moderation_action_id' => $action])->assertOk()->assertJsonPath('data.account_status', 'active');
        $this->apply($target, 'restore', $session, ['moderation_action_id' => $action])->assertConflict();
        $this->assertDatabaseHas('moderation_actions', ['id' => $action, 'status' => 'revoked', 'revoked_by' => $actor->id]);
        DB::table('sessions')->insert((array) $oldPayload);
        $this->withCredentials()->withCookie($web->getName(), $web->getValue())->getJson('/test/protected')->assertForbidden();
        $this->adminRequest('GET', 'auth/me', $session)->assertOk();
    }

    public function test_permanent_operations_require_single_use_proof_and_preserve_other_restrictions(): void
    {
        [$admin, , $ordinaryCodes] = $this->createAdminWithTotp();
        [$super, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $ordinary = $this->authenticate($admin, $ordinaryCodes[0]);
        $privileged = $this->authenticate($super, $codes[0]);
        $target = User::factory()->create();
        $another = User::factory()->create();
        $tracker = Tracker::factory()->create(['user_id' => $target->id]);
        $temporary = $this->apply($target, 'suspend', $privileged, ['duration_days' => 7])->assertOk()->json('data.moderation_action_id');
        $this->apply($target, 'ban', $ordinary)->assertForbidden();
        $this->apply($target, 'restore', $ordinary, ['moderation_action_id' => $temporary])->assertForbidden();
        $this->apply($target, 'ban', $privileged)->assertForbidden()->assertJsonPath('code', 'REAUTHENTICATION_REQUIRED');
        $this->reauth($privileged, $codes[1])->assertOk();
        $ban = $this->apply($target, 'ban', $privileged)->assertOk()->assertJsonPath('data.account_status', 'banned')->json('data.moderation_action_id');
        $this->apply($another, 'ban', $privileged)->assertForbidden();
        $this->apply($target, 'restore', $ordinary, ['moderation_action_id' => $ban])->assertConflict();
        $this->apply($target, 'unban', $ordinary, ['moderation_action_id' => $ban])->assertForbidden();
        $this->reauth($privileged, $codes[2])->assertOk();
        $this->apply($target, 'unban', $privileged, ['moderation_action_id' => $ban])->assertOk()->assertJsonPath('data.account_status', 'suspended');
        $this->assertDatabaseHas('moderation_actions', ['id' => $temporary, 'status' => 'active']);
        $this->assertDatabaseHas('trackers', ['id' => $tracker->id, 'user_id' => $target->id]);
        $this->assertDatabaseHas('moderation_actions', ['id' => $ban, 'status' => 'revoked']);
    }

    public function test_expiration_is_idempotent_and_never_cancels_voluntary_lifecycle_state(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($actor, $codes[0]);
        $target = User::factory()->create();
        $voluntary = User::factory()->create();
        $action = $this->apply($target, 'suspend', $session, ['duration_days' => 1])->assertOk()->json('data.moderation_action_id');
        $second = $this->apply($voluntary, 'suspend', $session, ['duration_days' => 1])->assertOk()->json('data.moderation_action_id');
        $voluntary->forceFill(['account_status' => 'pending_deletion', 'deletion_requested_at' => now()])->save();
        $this->apply($voluntary, 'restore', $session, ['moderation_action_id' => $second])->assertConflict();

        $this->travel(1)->days();
        $this->assertTrue(app(AccountAccess::class)->permits($target->refresh(), 2));
        $this->assertFalse(app(AccountAccess::class)->permits($voluntary->refresh(), 2));
        $this->artisan('moderation:expire-suspensions')->expectsOutput('Expired 2 temporary suspensions.')->assertSuccessful();
        $this->artisan('moderation:expire-suspensions')->expectsOutput('Expired 0 temporary suspensions.')->assertSuccessful();
        $this->assertSame('active', $target->refresh()->account_status);
        $this->assertSame('pending_deletion', $voluntary->refresh()->account_status);
        $this->assertSame('expired', ModerationAction::findOrFail($action)->status);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => null, 'target_id' => $target->id, 'action' => 'user.suspension_expired']);
        $this->assertSame(1, $target->notifications()->where('type', 'user.suspension_expired')->count());
    }

    public function test_csrf_is_enforced_and_dashboard_cache_reflects_committed_mutations_after_its_ttl(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($actor, $codes[0]);
        $target = User::factory()->create(['created_at' => now()->subDay()]);
        $this->adminRequest('GET', 'dashboard/overview', $session)->assertOk()->assertJsonPath('data.users.suspended', 0);
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->call('POST', '/api/v1/admin/users/'.$target->id.'/suspend', cookies: [
            self::ADMIN_COOKIE => $session->getCookie(self::ADMIN_COOKIE, false)->getValue(),
        ], server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => 'invalid'])
            ->assertStatus(419)->assertJsonPath('code', 'CSRF_TOKEN_MISMATCH');
        $this->assertDatabaseCount('moderation_actions', 0);
        $this->apply($target, 'suspend', $session, ['duration_days' => 1])->assertOk();
        $this->adminRequest('GET', 'dashboard/overview', $session)->assertOk()->assertJsonPath('data.users.suspended', 0);
        $this->travel(61)->seconds();
        $this->adminRequest('GET', 'dashboard/overview', $session)->assertOk()->assertJsonPath('data.users.suspended', 1);
        $events = $this->adminRequest('GET', 'dashboard/recent-activity', $session)->assertOk();
        $this->assertContains('user_moderation_action_created', array_column($events->json('data.items'), 'type'));
    }

    public function test_required_audit_failure_rolls_back_status_credentials_and_notification(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($actor, $codes[0]);
        $target = User::factory()->create(['remember_token' => 'audit-rollback-fixture'])->refresh();
        AuditLog::creating(fn () => throw new \RuntimeException('Fixture audit persistence failure.'));

        $this->apply($target, 'suspend', $session, ['duration_days' => 3], 'audit-rollback-1')
            ->assertStatus(500)->assertJsonPath('code', 'INTERNAL_SERVER_ERROR');
        $this->assertSame('active', $target->refresh()->account_status);
        $this->assertSame(1, $target->auth_version);
        $this->assertSame('audit-rollback-fixture', $target->remember_token);
        $this->assertDatabaseCount('moderation_actions', 0);
        $this->assertDatabaseCount('user_moderation_requests', 0);
        $this->assertSame(0, $target->notifications()->count());
    }

    public function test_user_mutations_have_a_separate_administrative_rate_limit(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($actor, $codes[0]);
        $target = User::factory()->create();
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->apply($target, 'warn', $session, key: 'rate-limit-fixture')->assertOk();
        }
        $this->apply($target, 'warn', $session, key: 'rate-limit-fixture')->assertTooManyRequests()->assertHeader('Retry-After');
        $this->adminRequest('GET', 'users', $session)->assertOk();
        $this->assertDatabaseCount('moderation_actions', 1);
    }

    public function test_expiry_processes_equal_timestamps_across_batch_boundaries(): void
    {
        Notification::fake();
        $this->freezeTime();
        $users = User::factory()->count(101)->create(['account_status' => 'suspended']);
        DB::table('moderation_actions')->insert($users->map(fn (User $user) => [
            'target_type' => 'user', 'target_id' => $user->id, 'action_type' => 'suspend_account',
            'status' => 'active', 'reason' => self::REASON, 'starts_at' => now()->subDay(), 'ends_at' => now(),
        ])->all());

        $this->artisan('moderation:expire-suspensions')->expectsOutput('Expired 101 temporary suspensions.')->assertSuccessful();
        $this->assertSame(101, User::query()->where('account_status', 'active')->count());
        $this->assertSame(101, ModerationAction::query()->where('status', 'expired')->count());
        Notification::assertCount(101);
    }

    private function apply(User $user, string $operation, TestResponse $session, array $data = [], ?string $key = null): TestResponse
    {
        $this->withServerVariables($key ? ['HTTP_IDEMPOTENCY_KEY' => $key] : []);

        return $this->adminRequest('POST', 'users/'.$user->id.'/'.$operation, $session, $data + ['reason' => self::REASON]);
    }
}
