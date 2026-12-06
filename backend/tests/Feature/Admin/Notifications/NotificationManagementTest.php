<?php

namespace Tests\Feature\Admin\Notifications;

use App\Jobs\ProcessAdminBroadcast;
use App\Models\Account\User;
use App\Models\Account\UserSetting;
use App\Models\Admin\AuditLog;
use App\Models\Tracking\Reminder;
use App\Models\Tracking\Tracker;
use App\Services\Admin\BroadcastAudience;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class NotificationManagementTest extends AdminAuthTestCase
{
    private function login(string $role = 'super_admin'): array
    {
        [$admin, , $codes] = $this->createAdminWithTotp(['role' => $role]);

        return [$this->authenticate($admin, $codes[0]), $codes];
    }

    private function message(): array
    {
        return ['audience' => 'adult_users', 'title' => 'Service notice', 'body' => 'A scheduled service notice for members.', 'confirm' => true];
    }

    public function test_read_routes_require_super_admin_and_hide_private_payloads(): void
    {
        $user = User::factory()->create();
        $id = (string) Str::uuid();
        DB::table('notifications')->insert(['id' => $id, 'type' => 'Private\\Notification', 'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id, 'data' => json_encode(['body' => 'secret-payload-sentinel']), 'created_at' => now(), 'updated_at' => now()]);
        $tracker = Tracker::factory()->create(['user_id' => $user->id, 'title' => 'private-tracker-sentinel']);
        Reminder::factory()->create(['user_id' => $user->id, 'tracker_id' => $tracker->id, 'schedule' => ['type' => 'daily', 'secret' => 'private-schedule-sentinel'],
            'is_active' => true, 'next_run_at' => now()->subMinute()]);
        foreach (['notifications', 'notifications/statistics', 'notifications/'.$id, 'notifications/broadcasts', 'reminders', 'reminders/statistics'] as $path) {
            $this->adminRequest('GET', $path)->assertUnauthorized();
        }
        [$ordinary] = $this->login('admin');
        $this->adminRequest('GET', 'notifications', $ordinary)->assertForbidden();
        $this->adminRequest('GET', 'reminders', $ordinary)->assertForbidden();
        [$super] = $this->login();
        foreach (['notifications', 'notifications/statistics', 'notifications/'.$id, 'notifications/broadcasts', 'reminders', 'reminders/statistics'] as $path) {
            $response = $this->adminRequest('GET', $path, $super)->assertOk();
            foreach (['secret-payload-sentinel', 'private-tracker-sentinel', 'private-schedule-sentinel', $user->email] as $private) {
                $this->assertStringNotContainsString($private, $response->getContent());
            }
        }
        $this->adminRequest('GET', 'notifications/statistics', $super)->assertJsonPath('data.retained_records', 1)->assertJsonPath('data.unread_records', 1);
        $this->adminRequest('GET', 'reminders/statistics', $super)->assertJsonPath('data.active', 1)->assertJsonPath('data.due', 1);
    }

    public function test_preview_and_delivery_exclude_minors_restrictions_and_explicit_opt_out(): void
    {
        Queue::fake();
        [$client, $codes] = $this->login();
        $eligible = User::factory()->create();
        User::factory()->minor()->create();
        User::factory()->suspended()->create();
        $optedOut = User::factory()->create();
        UserSetting::forceCreate(['user_id' => $optedOut->id, 'notification_preferences' => ['system_broadcasts' => false], 'onboarding_state' => []]);
        $this->adminRequest('POST', 'notifications/broadcasts/preview', $client, array_diff_key($this->message(), ['confirm' => true]))->assertOk()
            ->assertJsonPath('data.eligible_recipients', 1);
        $this->adminRequest('POST', 'notifications/broadcasts', $client, $this->message())->assertForbidden();
        $this->reauth($client, $codes[1])->assertOk();
        $this->adminRequest('POST', 'notifications/broadcasts', $client, $this->message())->assertUnprocessable();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'broadcast-test-001']);
        $response = $this->adminRequest('POST', 'notifications/broadcasts', $client, $this->message())->assertStatus(202);
        $id = $response->json('data.id');
        Queue::assertPushed(ProcessAdminBroadcast::class);
        $this->assertSame(0, DB::table('notifications')->count());
        (new ProcessAdminBroadcast($id))->handle(app(BroadcastAudience::class));
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $eligible->id]);
        $this->assertSame(1, DB::table('notifications')->count());
        (new ProcessAdminBroadcast($id))->handle(app(BroadcastAudience::class));
        $this->assertSame(1, DB::table('notifications')->count());
        $this->adminRequest('GET', 'notifications/broadcasts/'.$id, $client)->assertJsonPath('data.delivered', 1);
        $this->assertSame(1, AuditLog::where('action', 'notifications.broadcast.created')->count());
    }

    public function test_validation_idempotency_and_cancellation_stop_pending_delivery(): void
    {
        Queue::fake();
        [$client, $codes] = $this->login();
        User::factory()->create();
        $this->adminRequest('POST', 'notifications/broadcasts/preview', $client, array_replace($this->message(), ['audience' => 'admins']))->assertUnprocessable();
        $this->adminRequest('POST', 'notifications/broadcasts/preview', $client, array_replace($this->message(), ['body' => '<script>send()</script>']))->assertUnprocessable();
        $this->reauth($client, $codes[1])->assertOk();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'broadcast-test-002']);
        $id = $this->adminRequest('POST', 'notifications/broadcasts', $client, $this->message())->assertStatus(202)->json('data.id');
        $this->adminRequest('POST', 'notifications/broadcasts', $client, $this->message())->assertForbidden();
        $this->reauth($client, $codes[2])->assertOk();
        $this->adminRequest('POST', 'notifications/broadcasts', $client, $this->message())->assertStatus(202)->assertJsonPath('data.id', $id);
        $this->reauth($client, $codes[3])->assertOk();
        $this->adminRequest('POST', 'notifications/broadcasts', $client, array_replace($this->message(), ['title' => 'Changed notice']))->assertConflict();
        $this->reauth($client, $codes[4])->assertOk();
        $this->adminRequest('POST', 'notifications/broadcasts/'.$id.'/cancel', $client)->assertOk()->assertJsonPath('data.status', 'cancelled');
        (new ProcessAdminBroadcast($id))->handle(app(BroadcastAudience::class));
        $this->assertSame(0, DB::table('notifications')->count());
        $this->assertSame(1, AuditLog::where('action', 'notifications.broadcast.cancelled')->count());
    }

    public function test_eligibility_is_rechecked_and_audit_failure_rolls_back_creation(): void
    {
        Queue::fake();
        [$client, $codes] = $this->login();
        $user = User::factory()->create();
        $this->reauth($client, $codes[1])->assertOk();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'broadcast-test-003']);
        $id = $this->adminRequest('POST', 'notifications/broadcasts', $client, $this->message())->assertStatus(202)->json('data.id');
        $user->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now()])->save();
        (new ProcessAdminBroadcast($id))->handle(app(BroadcastAudience::class));
        $this->assertSame(0, DB::table('notifications')->count());
        $this->assertSame(0, DB::table('admin_broadcast_deliveries')->count());
        $this->assertDatabaseHas('admin_broadcasts', ['id' => $id, 'status' => 'completed']);

        $this->reauth($client, $codes[2])->assertOk();
        $user->forceFill(['account_status' => 'active', 'deactivated_at' => null])->save();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'broadcast-test-004']);
        AuditLog::creating(fn () => throw new \RuntimeException('audit unavailable'));
        try {
            $this->adminRequest('POST', 'notifications/broadcasts', $client, $this->message())->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertSame(1, DB::table('admin_broadcasts')->count());
        $this->assertSame(1, AuditLog::where('action', 'notifications.broadcast.created')->count());
    }

    public function test_broadcast_mutation_requires_real_csrf(): void
    {
        [$client, $codes] = $this->login();
        User::factory()->create();
        $this->reauth($client, $codes[1])->assertOk();
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->adminRequest('POST', 'notifications/broadcasts', $client, $this->message(), cookies: [])->assertStatus(419);
        $this->assertSame(0, DB::table('admin_broadcasts')->count());
    }
}
