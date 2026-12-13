<?php

namespace Tests\Feature\Admin\Marketplace;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Commerce\Purchase;
use App\Models\Creator\CreatorProfile;
use App\Models\Media\MediaAsset;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MarketplaceMigrationTest extends TestCase
{
    public function test_additive_review_integrity_migration_preserves_editions_purchases_and_constraints(): void
    {
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $migration = require database_path('migrations/2026_12_06_210000_add_marketplace_review_integrity.php');
        $migration->down();
        $usersBefore = User::count();
        $mediaBefore = MediaAsset::count();
        $adminsBefore = Admin::count();
        $actor = Admin::factory()->create();
        $creator = CreatorProfile::forceCreate(['user_id' => User::factory()->create()->id, 'expertise' => 'Synthetic expertise',
            'public_author_name' => 'Synthetic migration author', 'status' => 'active', 'approved_at' => now()]);
        $product = Product::factory()->create(['creator_profile_id' => $creator->id, 'book_id' => null, 'type' => 'guide']);
        $media = MediaAsset::factory()->create(['uploaded_by' => $creator->user_id]);
        $version = ProductVersion::factory()->create(['product_id' => $product->id, 'file_media_id' => $media->id,
            'status' => 'approved', 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'submitted_at' => now()]);
        $buyer = User::factory()->create();
        $purchase = Purchase::factory()->create(['buyer_id' => $buyer->id, 'product_version_id' => $version->id]);
        $original = [$product->fresh()->getRawOriginal(), $version->fresh()->getRawOriginal(), $purchase->fresh()->getRawOriginal()];
        try {
            $migration->up();
            foreach ([$product, $version, $purchase] as $index => $row) {
                foreach ($original[$index] as $field => $value) {
                    $this->assertSame($value, $row->fresh()->getRawOriginal($field));
                }
            }
            $this->assertNull($version->fresh()->assigned_to_admin_id);
            $this->assertNull($version->fresh()->approved_file_checksum);
            $this->assertNull($version->fresh()->approved_book_revision);
            $this->assertNull($product->fresh()->publication_status_before_suspension);
            try {
                DB::table('product_versions')->where('id', $version->id)->update(['assigned_to_admin_id' => 999999999]);
                $this->fail('Assignment must retain its administrator FK.');
            } catch (QueryException $error) {
                $this->assertSame('23000', $error->errorInfo[0]);
            }
            try {
                ProductVersion::factory()->create(['product_id' => $product->id, 'file_media_id' => $media->id, 'version_number' => $version->version_number]);
                $this->fail('Edition number uniqueness must survive the migration.');
            } catch (QueryException $error) {
                $this->assertSame('23000', $error->errorInfo[0]);
            }
            DB::table('product_versions')->where('id', $version->id)->update(['assigned_to_admin_id' => $actor->id]);
            $actor->delete();
            $this->assertNull($version->fresh()->assigned_to_admin_id);
            // Historical reviewer FK also nulls on deletion; it is not reinterpreted as assignment.
            $original[1]['reviewed_by'] = null;
            $migration->down();
            $this->assertSame($original, [$product->fresh()->getRawOriginal(), $version->fresh()->getRawOriginal(), $purchase->fresh()->getRawOriginal()]);
            $migration->up();
        } finally {
            $purchase->delete();
            $version->delete();
            $product->delete();
            DB::table('media_assets')->whereIn('id', array_filter([$version->file_media_id, $version->cover_media_id]))->delete();
            DB::table('creator_applications')->where('user_id', $creator->user_id)->delete();
            $owner = $creator->user_id;
            $creator->delete();
            User::whereIn('id', [$owner, $buyer->id])->delete();
            $actor->delete();
            $this->assertSame($usersBefore, User::count());
            $this->assertSame($mediaBefore, MediaAsset::count());
            $this->assertSame($adminsBefore, Admin::count());
        }
    }
}
