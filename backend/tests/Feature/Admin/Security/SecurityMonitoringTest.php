<?php

namespace Tests\Feature\Admin\Security;

use App\Models\Account\User;
use App\Models\Admin\AuditLog;
use App\Models\Security\SecurityEvent;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class SecurityMonitoringTest extends AdminAuthTestCase
{
    private function login(string $role = 'super_admin'): array
    {
        [$admin, , $codes] = $this->createAdminWithTotp(['role' => $role]);

        return [$this->authenticate($admin, $codes[0]), $admin];
    }

    public function test_all_read_routes_require_correct_authority_and_settings_are_read_only(): void
    {
        $paths = ['audit-logs', 'audit-logs/statistics', 'audit-logs/1', 'security-events', 'security-events/statistics',
            'security-events/1', 'security/overview', 'security/settings'];
        foreach ($paths as $path) {
            $this->adminRequest('GET', $path)->assertUnauthorized();
        }
        [$ordinary] = $this->login('admin');
        foreach ($paths as $path) {
            $this->adminRequest('GET', $path, $ordinary)->assertForbidden();
        }
        [$super] = $this->login();
        $this->adminRequest('GET', 'security/settings', $super)->assertOk()
            ->assertJsonPath('data.admin_totp_required', true)->assertJsonPath('data.editable_settings', []);
        $this->adminRequest('PATCH', 'security/settings', $super, ['admin_totp_required' => false])->assertStatus(405);
        $this->assertSame(70, count(config('admin_permissions')));
    }

    public function test_audit_projection_redacts_historical_secrets_and_filters_safely(): void
    {
        [$client, $actor] = $this->login();
        $row = AuditLog::forceCreate(['actor_id' => $actor->id, 'action' => 'admin.security_invalidated', 'target_type' => 'admin',
            'target_id' => $actor->id, 'request_id' => '11111111-1111-4111-8111-111111111111',
            'before_data' => ['password' => 'private-password-sentinel', 'status' => 'active'],
            'after_data' => ['totp_secret' => 'private-totp-sentinel', 'token' => 'private-token-sentinel'],
            'reason' => 'private-reason-sentinel', 'occurred_at' => now()->subMinute()]);
        AuditLog::forceCreate(['actor_id' => null, 'action' => 'private-legacy-secret-sentinel', 'target_type' => 'private-target-sentinel',
            'target_id' => 123, 'request_id' => 'private-request-sentinel', 'occurred_at' => now()->subMinute()]);
        foreach (['audit-logs?period=today', 'audit-logs/'.$row->id, 'audit-logs/statistics?period=today'] as $path) {
            $response = $this->adminRequest('GET', $path, $client)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
            foreach (['private-password-sentinel', 'private-totp-sentinel', 'private-token-sentinel', 'private-reason-sentinel',
                'private-legacy-secret-sentinel', 'private-target-sentinel', 'private-request-sentinel'] as $private) {
                $this->assertStringNotContainsString($private, $response->getContent());
            }
        }
        $this->adminRequest('GET', 'audit-logs?period=today&category=admin&actor_id='.$actor->id, $client)->assertOk()
            ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.action', 'admin.security_invalidated');
        $this->adminRequest('GET', 'audit-logs/'.$row->id, $client)->assertJsonPath('data.request_id', '11111111-1111-4111-8111-111111111111');
        $this->adminRequest('GET', 'audit-logs?severity=critical', $client)->assertUnprocessable();
        $this->assertSame(2, DB::table('audit_logs')->count());
    }

    public function test_event_projection_and_statistics_use_only_recorded_events(): void
    {
        [$client, $admin] = $this->login();
        $user = User::factory()->create();
        $failure = SecurityEvent::create(['admin_id' => $admin->id, 'event_type' => 'admin_login_failed',
            'ip_address' => '192.0.2.42', 'user_agent' => 'private-agent-sentinel',
            'metadata' => ['password' => 'private-metadata-sentinel'], 'occurred_at' => now()->subMinute()]);
        SecurityEvent::create(['user_id' => $user->id, 'admin_id' => $admin->id, 'event_type' => 'user_account_banned', 'occurred_at' => now()->subMinute()]);
        SecurityEvent::create(['event_type' => 'private-legacy-event-sentinel', 'metadata' => ['secret' => 'legacy-secret-sentinel'], 'occurred_at' => now()->subMinute()]);
        foreach (['security-events?period=today', 'security-events/'.$failure->id, 'security-events/statistics?period=today', 'security/overview'] as $path) {
            $response = $this->adminRequest('GET', $path, $client)->assertOk();
            foreach (['192.0.2.42', 'private-agent-sentinel', 'private-metadata-sentinel', 'private-legacy-event-sentinel',
                'legacy-secret-sentinel'] as $private) {
                $this->assertStringNotContainsString($private, $response->getContent());
            }
        }
        $this->adminRequest('GET', 'security-events?period=today&event_type=admin_login_failed&admin_id='.$admin->id, $client)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $failure->id);
        $this->adminRequest('GET', 'security-events/statistics?period=today&event_type=admin_login_failed', $client)
            ->assertJsonPath('data.total_recorded', 1)->assertJsonPath('data.recorded_authentication_failures', 1);
        $this->adminRequest('GET', 'security-events?severity=high', $client)->assertUnprocessable();
    }

    public function test_no_setting_mutation_route_or_policy_override(): void
    {
        [$client] = $this->login();
        $this->adminRequest('PATCH', 'security/settings', $client, ['admin_totp_required' => false])->assertStatus(405);
        $this->assertSame(0, DB::table('system_settings')->where('key', 'security.admin_totp_required')->count());
    }
}
