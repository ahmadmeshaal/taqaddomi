<?php

namespace Tests\Feature\Admin\Marketplace;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Commerce\Purchase;
use App\Models\Creator\CreatorProfile;
use App\Models\Media\MediaAsset;
use App\Notifications\MarketplaceNotification;
use App\Services\Admin\AdminSessionService;
use App\Services\Admin\CreatorManagementService;
use App\Services\Admin\MarketplaceManagementService;
use App\Services\Marketplace\MarketplaceEligibility;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class MarketplaceConcurrencyTest extends TestCase
{
    public function test_actual_marketplace_services_serialize_conflicting_decisions_and_recheck_committed_state(): void
    {
        $primary = DB::connection();
        if ($primary->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent MariaDB InnoDB connections for version decisions, creator suspension, product restrictions and purchase revocation races.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        Notification::fake();
        Storage::fake('local');
        config(['database.connections.marketplace_contender' => $primary->getConfig()]);
        $second = DB::connection('marketplace_contender');
        $second->statement('SET SESSION innodb_lock_wait_timeout=1');
        $this->assertNotSame($primary->getPdo(), $second->getPdo());
        $adminsBefore = Admin::count();
        $actor = Admin::factory()->create(['role' => 'super_admin'])->refresh();
        AdminTwoFactor::forceCreate(['admin_id' => $actor->id, 'encrypted_secret' => (new Google2FA)->generateSecretKey(), 'confirmed_at' => now(), 'last_used_time_step' => 0, 'recovery_code_hashes' => []]);
        $creator = CreatorProfile::forceCreate(['user_id' => User::factory()->create()->id, 'expertise' => 'Synthetic expertise',
            'public_author_name' => 'Synthetic concurrency author', 'status' => 'active', 'approved_at' => now()]);
        $bytes = "%PDF-1.4\n% Synthetic concurrency fixture\n%%EOF\n";
        Storage::disk('local')->put('marketplace-race.pdf', $bytes);
        $file = MediaAsset::factory()->create(['uploaded_by' => $creator->user_id, 'storage_disk' => 'local', 'storage_path' => 'marketplace-race.pdf',
            'mime_type' => 'application/pdf', 'size_bytes' => strlen($bytes), 'checksum' => hash('sha256', $bytes), 'processing_status' => 'ready']);
        $product = Product::factory()->create(['creator_profile_id' => $creator->id, 'type' => 'guide', 'book_id' => null, 'status' => 'published']);
        $versions = collect([1, 2, 3])->map(fn ($number) => ProductVersion::factory()->create(['product_id' => $product->id, 'version_number' => $number,
            'file_media_id' => $file->id, 'status' => 'pending_review', 'submitted_at' => now()]));
        $buyer = User::factory()->create();
        $purchase = Purchase::factory()->create(['buyer_id' => $buyer->id, 'product_version_id' => $versions[0]->id]);
        $service = app(MarketplaceManagementService::class);
        try {
            foreach ($versions as $version) {
                $service->mutate($this->request($actor), 'product_version', $version->id, 'review');
            }
            // Independent sessions with the same authorized reviewer must serialize conflicting decisions.
            $primary->transaction(function () use ($service, $actor, $versions) {
                $service->mutate($this->request($actor), 'product_version', $versions[0]->id, 'approve');
                $this->waits(fn () => $service->mutate($this->request($actor), 'product_version', $versions[0]->id, 'reject'));
            });
            $this->conflict(fn () => $service->mutate($this->request($actor), 'product_version', $versions[0]->id, 'reject'));
            $this->assertSame('approved', $versions[0]->fresh()->status);

            // Approval wins first; later suspension removes all new-sale eligibility.
            $primary->transaction(function () use ($service, $actor, $versions, $creator) {
                $service->mutate($this->request($actor), 'product_version', $versions[1]->id, 'approve');
                $this->waits(fn () => app(CreatorManagementService::class)->mutate($this->request($actor), 'creator_profile', $creator->id, 'suspend'));
            });
            app(CreatorManagementService::class)->mutate($this->request($actor), 'creator_profile', $creator->id, 'suspend');
            $this->assertFalse(app(MarketplaceEligibility::class)->permits($product->fresh()));
            $this->conflict(fn () => $service->mutate($this->request($actor), 'product_version', $versions[2]->id, 'approve'));
            app(CreatorManagementService::class)->mutate($this->request($actor), 'creator_profile', $creator->id, 'restore');
            // Reverse order: a committed creator suspension must prevent approval.
            $primary->transaction(function () use ($service, $actor, $versions, $creator) {
                app(CreatorManagementService::class)->mutate($this->request($actor), 'creator_profile', $creator->id, 'suspend');
                $this->waits(fn () => $service->mutate($this->request($actor), 'product_version', $versions[2]->id, 'approve'));
            });
            $this->conflict(fn () => $service->mutate($this->request($actor), 'product_version', $versions[2]->id, 'approve'));
            app(CreatorManagementService::class)->mutate($this->request($actor), 'creator_profile', $creator->id, 'restore');

            $action = $service->mutate($this->request($actor), 'product', $product->id, 'suspend')['moderation_action_id'];
            $primary->transaction(function () use ($service, $actor, $product, $action) {
                $service->mutate($this->request($actor, ['moderation_action_id' => $action], true), 'product', $product->id, 'restore');
                $this->waits(fn () => $service->mutate($this->request($actor), 'product', $product->id, 'suspend'));
            });
            $newAction = $service->mutate($this->request($actor), 'product', $product->id, 'suspend')['moderation_action_id'];
            $this->assertNotSame($action, $newAction);
            $this->conflict(fn () => $service->mutate($this->request($actor, ['moderation_action_id' => $action], true), 'product', $product->id, 'restore'));
            $this->assertSame('suspended', $product->fresh()->status);

            // Product suspension also prevents a competing approval after the wait.
            $primary->transaction(function () use ($service, $actor, $product, $versions) {
                $service->mutate($this->request($actor), 'product', $product->id, 'suspend');
                $this->waits(fn () => $service->mutate($this->request($actor), 'product_version', $versions[2]->id, 'approve'));
            });
            $this->conflict(fn () => $service->mutate($this->request($actor), 'product_version', $versions[2]->id, 'approve'));
            $proof1 = $this->request($actor, proof: true);
            $proof2 = $this->request($actor, proof: true);
            $original = array_intersect_key($purchase->fresh()->getRawOriginal(), array_flip(['buyer_id', 'product_version_id', 'price_at_purchase', 'currency', 'purchased_at']));
            $primary->transaction(function () use ($service, $purchase, $proof1, $proof2) {
                $service->mutate($proof1, 'purchase', $purchase->id, 'revoke');
                $this->waits(fn () => $service->mutate($proof2, 'purchase', $purchase->id, 'revoke'));
            });
            $service->mutate($proof2, 'purchase', $purchase->id, 'revoke');
            $this->assertSame('revoked', $purchase->fresh()->status);
            $this->assertSame($original, array_intersect_key($purchase->fresh()->getRawOriginal(), $original));
            $this->assertSame(1, DB::table('audit_logs')->where('action', 'marketplace.purchase_revoked')->where('target_id', $purchase->id)->count());
            Notification::assertSentToTimes($buyer, MarketplaceNotification::class, 1);
            $this->assertNull(DB::table('admin_sessions')->where('id', $proof2->session()->getId())->value('reauthenticated_at'));
        } finally {
            DB::setDefaultConnection('tests');
            DB::table('content_moderation_requests')->where('admin_id', $actor->id)->delete();
            DB::table('audit_logs')->where('actor_id', $actor->id)->delete();
            DB::table('admin_sessions')->where('user_id', $actor->id)->delete();
            DB::table('moderation_actions')->where('target_type', 'product')->where('target_id', $product->id)->delete();
            $purchase->delete();
            ProductVersion::where('product_id', $product->id)->delete();
            $product->delete();
            $file->delete();
            DB::table('creator_applications')->where('user_id', $creator->user_id)->delete();
            $ownerId = $creator->user_id;
            $creator->delete();
            User::whereIn('id', [$ownerId, $buyer->id])->delete();
            $actor->delete();
            $this->assertSame($adminsBefore, Admin::count());
            DB::purge('marketplace_contender');
        }
    }

    private function request(Admin $actor, array $input = [], bool $proof = false): Request
    {
        $request = Request::create('/api/v1/admin/marketplace', 'POST', $input + ['reason' => 'Synthetic concurrent marketplace decision.']);
        $request->setUserResolver(fn () => $actor);
        $session = new Store('admin', new ArraySessionHandler(30));
        $session->put(['admin_auth_version' => $actor->auth_version, 'admin_authenticated_at' => now()->timestamp, 'admin_expires_at' => now()->addHours(8)->timestamp]);
        $request->setLaravelSession($session);
        if ($proof) {
            DB::table('admin_sessions')->insert(['id' => $session->getId(), 'user_id' => $actor->id, 'payload' => '', 'last_activity' => now()->timestamp,
                'reauthenticated_at' => now()->timestamp] + AdminSessionService::metadata($session, $actor->id));
        }

        return $request;
    }

    private function waits(callable $operation): void
    {
        DB::setDefaultConnection('marketplace_contender');
        try {
            $operation();
            $this->fail('Competing marketplace mutation bypassed domain locks.');
        } catch (QueryException $error) {
            $this->assertSame(1205, $error->errorInfo[1]);
        } finally {
            DB::setDefaultConnection('tests');
        }
    }

    private function conflict(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Marketplace mutation ignored committed conflicting state.');
        } catch (\Throwable $error) {
            $this->assertInstanceOf(HttpExceptionInterface::class, $error);
            $this->assertSame(409, $error->getStatusCode());
        }
    }
}
