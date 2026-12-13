<?php

namespace Tests\Feature\Admin\Marketplace;

use App\Models\Account\User;
use App\Models\Admin\AuditLog;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Commerce\Purchase;
use App\Models\Creator\Book;
use App\Models\Creator\BookChapter;
use App\Models\Creator\CreatorProfile;
use App\Models\Media\MediaAsset;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Tracking\Tracker;
use App\Services\Marketplace\MarketplaceEligibility;
use App\Services\Marketplace\PurchaseEntitlement;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class MarketplaceManagementTest extends AdminAuthTestCase
{
    private const REASON = 'Synthetic marketplace decision reviewed against policy.';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function artifact(User $owner): MediaAsset
    {
        $bytes = "%PDF-1.4\n% Synthetic artifact, not a malware or semantic PDF validation fixture.\n%%EOF\n";
        $path = 'private-fixtures/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($path, $bytes);

        return MediaAsset::factory()->create(['uploaded_by' => $owner->id, 'storage_disk' => 'local', 'storage_path' => $path,
            'mime_type' => 'application/pdf', 'size_bytes' => strlen($bytes), 'checksum' => hash('sha256', $bytes), 'processing_status' => 'ready']);
    }

    private function fixture(string $type = 'book'): array
    {
        $creator = CreatorProfile::factory()->create();
        $file = $this->artifact($creator->user);
        $tracker = Tracker::factory()->create(['user_id' => $creator->user_id, 'visibility' => 'private', 'title' => 'Private source tracker sentinel.']);
        $book = Book::factory()->create(['creator_profile_id' => $creator->id, 'source_tracker_id' => $tracker->id,
            'source_manifest' => ['private-source-manifest-sentinel'], 'status' => 'ready', 'revision' => 1, 'export_status' => 'completed',
            'exported_revision' => 1, 'exported_at' => now(), 'pdf_media_id' => $file->id]);
        $chapter = BookChapter::factory()->create(['book_id' => $book->id, 'content' => 'Private authored chapter sentinel.']);
        $product = Product::factory()->create(['creator_profile_id' => $creator->id, 'book_id' => $type === 'book' ? $book->id : null, 'type' => $type, 'status' => 'published']);
        $version = ProductVersion::factory()->create(['product_id' => $product->id, 'file_media_id' => $file->id,
            'status' => 'pending_review', 'submitted_at' => now(), 'price' => '7.125', 'currency' => 'JOD', 'description_snapshot' => 'Private submitted snapshot sentinel.']);

        return compact('creator', 'file', 'tracker', 'book', 'chapter', 'product', 'version');
    }

    private function mutate($login, string $path, array $input = [])
    {
        return $this->adminRequest('POST', $path, $login, $input + ['reason' => self::REASON]);
    }

    private function approve($login, ProductVersion $version): void
    {
        $this->mutate($login, 'marketplace/versions/'.$version->id.'/review')->assertOk();
        $this->mutate($login, 'marketplace/versions/'.$version->id.'/approve')->assertOk();
    }

    public function test_all_read_routes_metadata_filters_and_explicit_review_inspection(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        extract($this->fixture());
        $purchase = Purchase::factory()->create(['product_version_id' => $version->id, 'price_at_purchase' => '1.001']);
        foreach (['books', 'books/statistics', 'books/'.$book->id, 'books/'.$book->id.'/chapters', 'books/'.$book->id.'/history',
            'marketplace/products', 'marketplace/products/statistics', 'marketplace/products/'.$product->id, 'marketplace/products/'.$product->id.'/versions',
            'marketplace/products/'.$product->id.'/history', 'marketplace/versions/'.$version->id, 'marketplace/purchases', 'marketplace/purchases/statistics', 'marketplace/purchases/'.$purchase->id] as $path) {
            $response = $this->adminRequest('GET', $path, $login)->assertOk();
            foreach ([$chapter->content, $tracker->title, 'private-source-manifest-sentinel', $file->storage_path, 'Private submitted snapshot sentinel.', 'buyer_id'] as $secret) {
                $this->assertStringNotContainsString($secret, $response->getContent());
            }
        }
        $this->adminRequest('GET', 'books?creator_id='.$creator->id.'&search='.$book->id, $login)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->adminRequest('GET', 'books/'.$book->id.'/chapters?version_id='.$version->id, $login)->assertForbidden();
        $this->mutate($login, 'marketplace/versions/'.$version->id.'/review')->assertOk();
        $this->adminRequest('GET', 'marketplace/versions/'.$version->id, $login)->assertOk()->assertJsonPath('data.description_snapshot', 'Private submitted snapshot sentinel.');
        $this->adminRequest('GET', 'books/'.$book->id.'/chapters?version_id='.$version->id, $login)->assertOk()->assertJsonPath('data.items.0.content', $chapter->content);
        $other = $this->fixture();
        $this->adminRequest('GET', 'books/'.$other['book']->id.'/chapters?version_id='.$version->id, $login)->assertNotFound();
        foreach (['search=private-text', 'sort_by=source_manifest', 'per_page=101'] as $query) {
            $this->adminRequest('GET', 'books?'.$query, $login)->assertUnprocessable();
        }
    }

    public function test_approval_preserves_snapshots_publication_intent_and_purchase_references(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        extract($this->fixture());
        $product->forceFill(['status' => 'draft'])->save();
        $purchase = Purchase::factory()->create(['product_version_id' => $version->id, 'price_at_purchase' => '1.001', 'currency' => 'USD']);
        $before = $purchase->fresh()->getRawOriginal();
        $this->mutate($login, 'marketplace/versions/'.$version->id.'/approve')->assertForbidden();
        $this->mutate($login, 'marketplace/versions/'.$version->id.'/review')->assertOk();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'market-approve-001']);
        $this->mutate($login, 'marketplace/versions/'.$version->id.'/approve')->assertOk();
        $this->mutate($login, 'marketplace/versions/'.$version->id.'/approve')->assertOk();
        $this->mutate($login, 'marketplace/versions/'.$version->id.'/approve', ['price' => '0.001'])->assertUnprocessable();
        $this->assertSame('7.125', $version->fresh()->price);
        $this->assertSame('draft', $product->fresh()->status);
        $this->assertSame($file->checksum, $version->fresh()->approved_file_checksum);
        $this->assertSame(1, $version->fresh()->approved_book_revision);
        $this->assertSame($before, $purchase->fresh()->getRawOriginal());
        $this->assertSame(1, $creator->user->notifications()->count());
        $this->assertSame(1, AuditLog::where('action', 'marketplace.version_approved')->count());
    }

    public function test_invalid_artifacts_stale_export_and_creator_restrictions_prevent_approval(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        foreach (['missing', 'changed', 'owner', 'stale', 'creator'] as $failure) {
            extract($this->fixture());
            $this->mutate($login, 'marketplace/versions/'.$version->id.'/review')->assertOk();
            match ($failure) {
                'missing' => Storage::disk('local')->delete($file->storage_path),
                'changed' => Storage::disk('local')->put($file->storage_path, 'Changed bytes.'),
                'owner' => $file->forceFill(['uploaded_by' => User::factory()->create()->id])->save(),
                'stale' => $book->forceFill(['revision' => 2])->save(),
                'creator' => $creator->forceFill(['status' => 'suspended'])->save(),
            };
            $this->mutate($login, 'marketplace/versions/'.$version->id.'/approve')->assertConflict();
            $this->assertSame('pending_review', $version->fresh()->status);
            $this->travel(61)->seconds();
        }
    }

    public function test_book_restriction_and_restoration_preserve_chapters_source_and_exports(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        extract($this->fixture());
        $before = [$book->fresh()->getRawOriginal(), $chapter->fresh()->getRawOriginal(), $tracker->fresh()->getRawOriginal()];
        $action = $this->mutate($login, 'books/'.$book->id.'/restrict')->assertOk()->json('data.moderation_action_id');
        $this->mutate($login, 'books/'.$book->id.'/restrict')->assertOk();
        $this->assertSame(1, ModerationAction::where('target_type', 'book')->count());
        $this->assertTrue(ModerationAction::findOrFail($action)->target->is($book));
        $this->mutate($login, 'books/'.$book->id.'/restore', ['moderation_action_id' => $action])->assertForbidden();
        $this->reauth($login, $codes[1])->assertOk();
        $this->mutate($login, 'books/'.$book->id.'/restore', ['moderation_action_id' => $action])->assertOk()->assertJsonPath('data.restricted', false);
        $this->assertSame($before, [$book->fresh()->getRawOriginal(), $chapter->fresh()->getRawOriginal(), $tracker->fresh()->getRawOriginal()]);
        $this->expectException(\InvalidArgumentException::class);
        $unsupported = new Report;
        $unsupported->reportable_type = 'book';
    }

    public function test_product_restore_requires_eligibility_and_preserves_original_publication_intent(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        extract($this->fixture());
        $this->approve($login, $version);
        $this->assertTrue(app(MarketplaceEligibility::class)->permits($product->fresh()));
        $action = $this->mutate($login, 'marketplace/products/'.$product->id.'/suspend')->assertOk()->json('data.moderation_action_id');
        $creator->forceFill(['status' => 'suspended'])->save();
        $this->reauth($login, $codes[1])->assertOk();
        $this->mutate($login, 'marketplace/products/'.$product->id.'/restore', ['moderation_action_id' => $action])->assertConflict();
        $creator->forceFill(['status' => 'active'])->save();
        $this->mutate($login, 'marketplace/products/'.$product->id.'/restore', ['moderation_action_id' => $action])->assertOk();
        $this->assertSame('published', $product->fresh()->status);
        $product->forceFill(['status' => 'draft'])->save();
        $action = $this->mutate($login, 'marketplace/products/'.$product->id.'/suspend')->assertOk()->json('data.moderation_action_id');
        $this->reauth($login, $codes[2])->assertOk();
        $this->mutate($login, 'marketplace/products/'.$product->id.'/restore', ['moderation_action_id' => $action])->assertOk()->assertJsonPath('data.status', 'draft');
        $bookAction = $this->mutate($login, 'books/'.$book->id.'/restrict')->assertOk();
        $this->assertFalse(app(MarketplaceEligibility::class)->permits($product->fresh()));
    }

    public function test_rejection_does_not_change_previous_approved_editions_or_purchases(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        extract($this->fixture());
        $this->approve($login, $version);
        $purchase = Purchase::factory()->create(['product_version_id' => $version->id]);
        $original = [$version->fresh()->getRawOriginal(), $purchase->fresh()->getRawOriginal()];
        $new = ProductVersion::factory()->create(['product_id' => $product->id, 'version_number' => 2, 'file_media_id' => $file->id, 'status' => 'pending_review', 'submitted_at' => now()]);
        $this->mutate($login, 'marketplace/versions/'.$new->id.'/review')->assertOk();
        $this->mutate($login, 'marketplace/versions/'.$new->id.'/reject')->assertOk();
        $this->assertSame($original, [$version->fresh()->getRawOriginal(), $purchase->fresh()->getRawOriginal()]);
        $this->assertSame($version->id, app(MarketplaceEligibility::class)->approvedVersion($product)->id);
    }

    public function test_new_approved_edition_does_not_rewrite_existing_purchase_or_old_snapshots(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        extract($this->fixture());
        $this->approve($login, $version);
        $purchase = Purchase::factory()->create(['product_version_id' => $version->id, 'price_at_purchase' => '1.001', 'currency' => 'USD']);
        $before = [$version->fresh()->getRawOriginal(), $purchase->fresh()->getRawOriginal()];
        $new = ProductVersion::factory()->create(['product_id' => $product->id, 'version_number' => 2, 'file_media_id' => $file->id,
            'price' => '99.999', 'currency' => 'JOD', 'status' => 'pending_review', 'submitted_at' => now()]);
        $this->approve($login, $new);
        $this->adminRequest('GET', 'marketplace/products/'.$product->id.'/versions?sort_by=id&sort_direction=asc&status=approved', $login)
            ->assertOk()->assertJsonPath('data.items.0.id', $version->id)->assertJsonPath('data.pagination.total', 2);
        $this->assertSame($new->id, app(MarketplaceEligibility::class)->approvedVersion($product)->id);
        $this->assertSame($before, [$version->fresh()->getRawOriginal(), $purchase->fresh()->getRawOriginal()]);
        $this->mutate($login, 'marketplace/versions/'.$version->id.'/reject')->assertConflict();
    }

    public function test_restoration_targets_only_one_action_and_cannot_bypass_other_restrictions(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        extract($this->fixture());
        $product->forceFill(['status' => 'unpublished'])->save();
        $first = $this->mutate($login, 'marketplace/products/'.$product->id.'/suspend')->assertOk()->json('data.moderation_action_id');
        $second = ModerationAction::forceCreate(['admin_id' => $actor->id, 'issuer_role' => 'super_admin', 'target_type' => 'product',
            'target_id' => $product->id, 'action_type' => 'restrict_distribution', 'reason' => self::REASON, 'status' => 'active', 'starts_at' => now()]);
        $this->reauth($login, $codes[1])->assertOk();
        $this->mutate($login, 'marketplace/products/'.$product->id.'/restore', ['moderation_action_id' => $first])->assertOk()
            ->assertJsonPath('data.status', 'suspended')->assertJsonPath('data.restricted', true);
        $this->assertNull($second->fresh()->revoked_at);
        $this->mutate($login, 'marketplace/products/'.$product->id.'/restore', ['moderation_action_id' => $second->id])->assertForbidden();
        $this->reauth($login, $codes[2])->assertOk();
        $this->mutate($login, 'marketplace/products/'.$product->id.'/restore', ['moderation_action_id' => $second->id])->assertOk()->assertJsonPath('data.status', 'unpublished');
        $this->reauth($login, $codes[3])->assertOk();
        $bookAction = $this->mutate($login, 'books/'.$book->id.'/restrict')->assertOk()->json('data.moderation_action_id');
        $this->mutate($login, 'marketplace/products/'.$product->id.'/restore', ['moderation_action_id' => $bookAction])->assertNotFound();
    }

    public function test_real_payment_record_is_rejected_by_engine_constraint_or_fails_closed_in_service(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        extract($this->fixture());
        if (DB::connection()->getDriverName() === 'mariadb') {
            $this->expectException(QueryException::class);
            Purchase::factory()->create(['product_version_id' => $version->id, 'is_demo' => false]);

            return;
        }
        $purchase = Purchase::factory()->create(['product_version_id' => $version->id, 'is_demo' => false]);
        $this->reauth($login, $codes[1])->assertOk();
        $this->mutate($login, 'marketplace/purchases/'.$purchase->id.'/revoke')->assertConflict();
        $this->assertSame('completed', $purchase->fresh()->status);
        $this->assertSame(0, AuditLog::where('action', 'marketplace.purchase_revoked')->count());
    }

    public function test_purchase_totals_are_decimal_safe_and_grouped_by_currency(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        extract($this->fixture());
        foreach ([['JOD', '0.100'], ['JOD', '0.200'], ['USD', '123.456']] as [$currency, $price]) {
            Purchase::factory()->create(['product_version_id' => $version->id, 'currency' => $currency, 'price_at_purchase' => $price]);
        }
        $this->adminRequest('GET', 'marketplace/purchases/statistics', $login)->assertOk()->assertJsonPath('data.total', 3)
            ->assertJsonPath('data.retained_values.0.currency', 'JOD')->assertJsonPath('data.retained_values.0.recorded_purchase_value', '0.300')
            ->assertJsonPath('data.retained_values.1.currency', 'USD')->assertJsonPath('data.retained_values.1.recorded_purchase_value', '123.456');
    }

    public function test_purchase_revocation_requires_proof_and_preserves_immutable_history(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        extract($this->fixture());
        $purchase = Purchase::factory()->create(['product_version_id' => $version->id, 'price_at_purchase' => '1.001', 'currency' => 'USD']);
        $before = $purchase->fresh()->only(['buyer_id', 'product_version_id', 'price_at_purchase', 'currency', 'purchased_at']);
        $creator->forceFill(['status' => 'revoked'])->save();
        $this->assertTrue(app(PurchaseEntitlement::class)->permits($purchase->buyer, $purchase->fresh()));
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'purchase-revoke-001']);
        $this->mutate($login, 'marketplace/purchases/'.$purchase->id.'/revoke')->assertForbidden();
        $this->reauth($login, $codes[1])->assertOk();
        $this->mutate($login, 'marketplace/purchases/'.$purchase->id.'/revoke')->assertOk();
        $this->mutate($login, 'marketplace/purchases/'.$purchase->id.'/revoke')->assertForbidden();
        $this->reauth($login, $codes[2])->assertOk();
        $this->mutate($login, 'marketplace/purchases/'.$purchase->id.'/revoke')->assertOk();
        $this->assertEquals($before, $purchase->fresh()->only(array_keys($before)));
        $this->assertFalse(app(PurchaseEntitlement::class)->permits($purchase->buyer, $purchase->fresh()));
        $this->assertSame(1, $purchase->buyer->notifications()->count());
        $this->assertSame(1, AuditLog::where('action', 'marketplace.purchase_revoked')->count());
    }

    public function test_audit_failure_blocks_inspection_and_rolls_back_reversal_and_proof(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        extract($this->fixture());
        $this->mutate($login, 'marketplace/versions/'.$version->id.'/review')->assertOk();
        $purchase = Purchase::factory()->create(['product_version_id' => $version->id]);
        $this->reauth($login, $codes[1])->assertOk();
        AuditLog::creating(fn () => throw new \RuntimeException('Synthetic marketplace audit failure'));
        try {
            $response = $this->adminRequest('GET', 'books/'.$book->id.'/chapters?version_id='.$version->id, $login)->assertStatus(500);
            $this->assertStringNotContainsString($chapter->content, $response->getContent());
            $this->mutate($login, 'marketplace/versions/'.$version->id.'/approve')->assertStatus(500);
            $this->mutate($login, 'marketplace/purchases/'.$purchase->id.'/revoke')->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertSame('pending_review', $version->fresh()->status);
        $this->assertSame('completed', $purchase->fresh()->status);
        $this->assertSame(0, $purchase->buyer->notifications()->count());
        $this->mutate($login, 'marketplace/purchases/'.$purchase->id.'/revoke')->assertOk();
    }

    public function test_authentication_permissions_csrf_and_validation_remain_enforced(): void
    {
        $this->adminRequest('GET', 'books')->assertUnauthorized();
        [$ordinary, , $ordinaryCodes] = $this->createAdminWithTotp();
        $ordinaryLogin = $this->authenticate($ordinary, $ordinaryCodes[0]);
        $this->adminRequest('GET', 'marketplace/products', $ordinaryLogin)->assertForbidden();
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $pending = $this->beginLogin($actor);
        $this->adminRequest('GET', 'books', $pending)->assertUnauthorized();
        $login = $this->verifyCode($pending, $codes[0])->assertOk();
        extract($this->fixture());
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->adminRequest('POST', 'books/'.$book->id.'/restrict')->assertStatus(419);
        $this->mutate($login, 'books/'.$book->id.'/restrict', ['report_id' => 999])->assertUnprocessable();
        $this->mutate($login, 'marketplace/versions/'.$version->id.'/review', ['reason' => '  '])->assertUnprocessable();
    }
}
