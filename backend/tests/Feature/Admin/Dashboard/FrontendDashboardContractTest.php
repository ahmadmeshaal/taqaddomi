<?php

namespace Tests\Feature\Admin\Dashboard;

use App\Models\Account\User;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Services\Admin\Dashboard\DashboardAnalytics;
use Carbon\Carbon;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class FrontendDashboardContractTest extends AdminAuthTestCase
{
    public function test_frontend_contract_fixture_uses_real_authorized_dashboard_responses(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $this->travelTo(Carbon::parse('2026-12-07 12:00:00', 'UTC'));
        $client = $this->authenticate($actor, $codes[0]);
        $user = User::factory()->create(['created_at' => now()->subMinute()]);
        $tracker = Tracker::factory()->create(['user_id' => $user->id, 'created_at' => now()->subMinute()]);
        Entry::factory()->create(['tracker_id' => $tracker->id, 'created_at' => now()->subMinute(), 'content' => 'Private fixture content']);
        $responses = [];
        foreach (array_keys(DashboardAnalytics::MODULE_PERMISSIONS) as $module) {
            $response = $this->adminRequest('GET', 'dashboard/'.$module.'?period=today', $client)->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertJsonStructure(['data' => ['period' => ['timezone', 'from', 'to'], 'generated_at', 'is_partial_period']]);
            $this->assertStringNotContainsString('Private fixture content', $response->getContent());
            $this->assertStringNotContainsString($user->email, $response->getContent());
            $responses[$module] = $response->json('data');
        }
        $this->assertSame(1, $responses['overview']['progress']['wapm']['current_week']);
        $this->assertSame(1, $responses['progress-activity']['entries_series'][0]['total_entries']);
        $this->assertSame(1, $responses['user-growth']['series'][0]['registrations']);
        $this->assertNull($responses['ai-usage']['summary']['recorded_input_tokens']);
        if (getenv('F03_EXPORT_CONTRACTS') === '1') {
            $path = dirname(base_path()).'/frontend/tests/fixtures/dashboard-contracts.json';
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0755, true);
            }
            file_put_contents($path, json_encode($responses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        }
    }
}
