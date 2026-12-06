<?php

namespace Tests\Feature\Admin\Settings;

use App\Models\Admin\AuditLog;
use App\Models\Admin\SystemSetting;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class PlatformSettingsTest extends AdminAuthTestCase
{
    private function login(string $role = 'super_admin'): array
    {
        [$admin, , $codes] = $this->createAdminWithTotp(['role' => $role]);

        return [$this->authenticate($admin, $codes[0]), $codes];
    }

    public function test_registry_status_and_capabilities_are_authorized_and_allowlisted(): void
    {
        SystemSetting::create(['key' => 'private.fixture', 'value' => 'private fixture value']);
        SystemSetting::create(['key' => 'dashboard.timezone', 'value' => ['private fixture value']]);
        [$ordinary] = $this->login('admin');
        [$client] = $this->login();
        foreach (['settings', 'settings/groups', 'settings/history', 'settings/dashboard.timezone', 'system/status', 'system/capabilities'] as $path) {
            $this->adminRequest('GET', $path)->assertUnauthorized();
            $this->adminRequest('GET', $path, $ordinary)->assertForbidden();
            $this->adminRequest('GET', $path, $client)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertDontSee('private fixture value');
        }
        $this->adminRequest('GET', 'settings/private.fixture', $client)->assertNotFound();
        $this->adminRequest('GET', 'settings/dashboard.timezone', $client)->assertJsonPath('data.persisted_state', 'invalid')
            ->assertJsonPath('data.effective_value', 'Asia/Amman');
        $this->adminRequest('GET', 'system/status', $client)->assertJsonPath('data.database', 'verified')
            ->assertJsonPath('data.queue.worker_status', 'unknown');
        $this->adminRequest('GET', 'system/capabilities', $client)->assertJsonPath('data.supported_languages', ['ar', 'en'])
            ->assertJsonPath('data.demo_subscription_grants.enabled', false);
        $this->adminRequest('PATCH', 'settings/dashboard.timezone', $ordinary)->assertForbidden();
    }

    public function test_updates_enforce_revision_and_fresh_proof_and_project_audit_history(): void
    {
        [$client, $codes] = $this->login();
        $path = 'settings/dashboard.timezone';
        $input = ['value' => 'Europe/Paris', 'expected_revision' => 0];
        $this->adminRequest('PATCH', $path, $client, $input)->assertForbidden();
        $this->reauth($client, $codes[1])->assertOk();
        $this->adminRequest('PATCH', 'settings/commerce.demo_enabled', $client, $input)->assertUnprocessable();
        $this->adminRequest('PATCH', 'settings/private.fixture', $client, $input)->assertNotFound();
        $this->adminRequest('PATCH', $path, $client, ['value' => ['UTC'], 'expected_revision' => 0])->assertUnprocessable();
        $this->adminRequest('PATCH', $path, $client, $input + ['override' => true])->assertUnprocessable();
        $this->adminRequest('PATCH', $path, $client, $input)->assertOk()->assertJsonPath('data.revision', 1);
        $this->adminRequest('PATCH', $path, $client, $input)->assertForbidden();
        $this->reauth($client, $codes[2])->assertOk();
        $this->adminRequest('PATCH', $path, $client, $input)->assertConflict();
        $this->adminRequest('GET', 'system/capabilities', $client)->assertJsonPath('data.reporting_timezone', 'Europe/Paris');
        $audit = AuditLog::where('action', 'settings.updated')->sole();
        $audit->forceFill(['reason' => 'private history fixture', 'before_data' => ['value' => 'private history fixture']])->save();
        $this->adminRequest('GET', 'settings/history', $client)->assertOk()->assertJsonPath('data.items.0.previous_value', null)
            ->assertJsonPath('data.items.0.value', 'Europe/Paris')->assertDontSee('private history fixture');
    }

    public function test_audit_failure_rolls_back_value_revision_and_proof(): void
    {
        [$client, $codes] = $this->login();
        $this->reauth($client, $codes[1])->assertOk();
        $input = ['value' => 'Europe/Paris', 'expected_revision' => 0];
        AuditLog::creating(fn () => throw new \RuntimeException('Synthetic audit failure'));
        try {
            $this->adminRequest('PATCH', 'settings/dashboard.timezone', $client, $input)->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->adminRequest('GET', 'settings/dashboard.timezone', $client)->assertJsonPath('data.revision', 0)
            ->assertJsonPath('data.persisted_value', null);
        $this->adminRequest('PATCH', 'settings/dashboard.timezone', $client, $input)->assertOk();
    }

    public function test_update_requires_csrf(): void
    {
        [$client] = $this->login();
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->adminRequest('PATCH', 'settings/dashboard.timezone', $client, ['value' => 'Europe/Paris', 'expected_revision' => 0], cookies: [])
            ->assertStatus(419);
    }
}
