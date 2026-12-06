<?php

namespace Tests\Feature\Admin\Appeals;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Moderation\AccountAppeal;
use App\Models\Moderation\ModerationAction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountAppealMigrationTest extends TestCase
{
    public function test_additive_upgrade_and_rollback_preserve_history_and_constraints(): void
    {
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $migration = require database_path('migrations/2026_12_06_190000_add_account_appeal_assignment.php');
        $migration->down();
        $actor = Admin::factory()->create();
        $user = User::factory()->create();
        $action = ModerationAction::forceCreate(['admin_id' => $actor->id, 'issuer_role' => 'admin', 'target_type' => 'user',
            'target_id' => $user->id, 'action_type' => 'suspend_account', 'reason' => 'Synthetic migration fixture.', 'status' => 'active']);
        $appeal = AccountAppeal::factory()->create(['user_id' => $user->id, 'moderation_action_id' => $action->id, 'status' => 'rejected',
            'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'resolved_at' => now(), 'resolution' => 'Historical fixture decision.'])->refresh();
        $before = $appeal->getRawOriginal();
        try {
            $migration->up();
            $upgraded = $appeal->fresh();
            foreach ($before as $field => $value) {
                $this->assertSame($value, $upgraded->getRawOriginal($field));
            }
            $this->assertNull($upgraded->assigned_to_admin_id);
            $this->assertNull($upgraded->escalated_at);
            try {
                DB::table('account_appeals')->insert(['user_id' => $user->id, 'moderation_action_id' => $action->id, 'reason' => 'Duplicate fixture.']);
                $this->fail('Existing owner/action uniqueness was lost.');
            } catch (QueryException $error) {
                $this->assertSame('23000', $error->errorInfo[0]);
            }
            try {
                DB::table('account_appeals')->where('id', $appeal->id)->update(['assigned_to_admin_id' => 999999999]);
                $this->fail('Assignment accepted a nonexistent administrator.');
            } catch (QueryException $error) {
                $this->assertSame('23000', $error->errorInfo[0]);
            }
            $migration->down();
            $this->assertSame($before, $appeal->fresh()->getRawOriginal());
            $migration->up();
            $this->assertNull($appeal->fresh()->assigned_to_admin_id);
        } finally {
            $appeal->delete();
            $action->delete();
            $user->delete();
            $actor->delete();
        }
    }
}
