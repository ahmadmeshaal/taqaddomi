<?php

namespace Tests\Feature\Admin\Creators;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Creator\CreatorApplication;
use App\Models\Creator\CreatorProfile;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CreatorMigrationTest extends TestCase
{
    public function test_review_assignment_upgrade_preserves_history_and_profile_uniqueness(): void
    {
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $migration = require database_path('migrations/2026_12_06_200000_add_creator_application_review_assignment.php');
        $migration->down();
        $actor = Admin::factory()->create();
        $user = User::factory()->create();
        $application = CreatorApplication::factory()->create(['user_id' => $user->id, 'status' => 'approved', 'reviewed_by' => $actor->id, 'reviewed_at' => now()])->refresh();
        $profile = CreatorProfile::forceCreate(['user_id' => $user->id, 'expertise' => 'Synthetic expertise', 'public_author_name' => 'Synthetic Author', 'approved_at' => now()])->refresh();
        $original = $application->getRawOriginal();
        $profileOriginal = $profile->getRawOriginal();
        try {
            $migration->up();
            foreach ($original as $field => $value) {
                $this->assertSame($value, $application->fresh()->getRawOriginal($field));
            }
            $this->assertNull($application->fresh()->assigned_to_admin_id);
            try {
                DB::table('creator_applications')->where('id', $application->id)->update(['assigned_to_admin_id' => 999999999]);
                $this->fail('Review assignment lost its administrator FK.');
            } catch (QueryException $error) {
                $this->assertSame('23000', $error->errorInfo[0]);
            }
            try {
                DB::table('creator_profiles')->insert(['user_id' => $user->id, 'expertise' => 'Duplicate', 'public_author_name' => 'Duplicate', 'approved_at' => now()]);
                $this->fail('Profile ownership uniqueness was lost.');
            } catch (QueryException $error) {
                $this->assertSame('23000', $error->errorInfo[0]);
            }
            $migration->down();
            $this->assertSame($original, $application->fresh()->getRawOriginal());
            $this->assertSame($profileOriginal, $profile->fresh()->getRawOriginal());
            $migration->up();
            $this->assertNull($application->fresh()->assigned_to_admin_id);
        } finally {
            $application->delete();
            $profile->delete();
            $user->delete();
            $actor->delete();
        }
    }
}
