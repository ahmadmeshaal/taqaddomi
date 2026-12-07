<?php

namespace Tests\Feature\Admin\Users;

use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class FrontendAccountsContractTest extends AdminAuthTestCase
{
    public function test_frontend_reads_use_real_safe_user_and_administrator_contracts(): void
    {
        [$super, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        [$ordinary] = $this->createAdminWithTotp(['role' => 'admin']);
        $client = $this->authenticate($super, $codes[0]);
        $user = User::factory()->minor()->create(['full_name' => 'Synthetic User', 'username' => 'synthetic_user']);
        ModerationAction::forceCreate(['admin_id' => $ordinary->id, 'issuer_role' => 'admin', 'target_type' => 'user',
            'target_id' => $user->id, 'action_type' => 'suspend_account', 'status' => 'active',
            'reason' => 'Synthetic policy violation for a contract fixture.', 'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(3)]);
        $user->forceFill(['account_status' => 'suspended'])->save();
        $responses = [];
        foreach ([
            'users' => 'users', 'userStatistics' => 'users/statistics', 'userDetail' => 'users/'.$user->id,
            'userActivity' => 'users/'.$user->id.'/activity-summary', 'userHistory' => 'users/'.$user->id.'/moderation-history',
            'administrators' => 'admins', 'administratorStatistics' => 'admins/statistics',
            'administratorDetail' => 'admins/'.$ordinary->id, 'administratorSessions' => 'admins/'.$ordinary->id.'/sessions',
            'administratorHistory' => 'admins/'.$ordinary->id.'/activity-history',
        ] as $name => $path) {
            $response = $this->adminRequest('GET', $path, $client)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
            $responses[$name] = $response->json('data');
            $this->assertStringNotContainsString('encrypted_secret', $response->getContent());
            $this->assertStringNotContainsString('password', $response->getContent());
        }
        $this->assertArrayNotHasKey('email', $responses['userDetail']['account']);
        $this->assertArrayNotHasKey('date_of_birth', $responses['userDetail']['account']);
        $this->assertArrayNotHasKey('published_posts', $responses['userActivity']);
        $this->assertSame('suspended', $responses['userDetail']['account']['effective_account_status']);
        $this->assertSame('admin', $responses['administratorDetail']['account']['role']);
        if (getenv('F04_EXPORT_CONTRACTS') === '1') {
            file_put_contents(dirname(base_path()).'/frontend/tests/fixtures/accounts-contracts.json',
                json_encode($responses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        }
    }
}
