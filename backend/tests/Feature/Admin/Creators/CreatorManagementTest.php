<?php

namespace Tests\Feature\Admin\Creators;

use App\Models\Account\User;
use App\Models\Admin\AuditLog;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Commerce\Purchase;
use App\Models\Creator\Book;
use App\Models\Creator\BookChapter;
use App\Models\Creator\CreatorApplication;
use App\Models\Creator\CreatorProfile;
use App\Models\Moderation\ModerationAction;
use App\Services\Creator\CreatorEligibility;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class CreatorManagementTest extends AdminAuthTestCase
{
    private const REASON = 'Synthetic creator eligibility reviewed against platform policy.';

    private function application(array $fields = []): CreatorApplication
    {
        return CreatorApplication::factory()->create($fields + ['experience' => 'Private experience sentinel.',
            'evidence' => ['url' => 'https://private.example.test/identity', 'storage_path' => 'private/identity-sentinel.pdf']]);
    }

    private function mutate($login, string $kind, $target, string $operation, array $input = [])
    {
        return $this->adminRequest('POST', $kind.'/'.$target->id.'/'.$operation, $login, $input + ['reason' => self::REASON]);
    }

    public function test_application_routes_filters_review_and_private_inspection_are_scoped(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $this->adminRequest('GET', 'creator-applications/statistics', $login)->assertOk()->assertJsonPath('data.total', 0)->assertJsonPath('data.average_decision_seconds', null);
        $application = $this->application();
        foreach (['creator-applications', 'creator-applications/'.$application->id, 'creator-applications/'.$application->id.'/history'] as $path) {
            $response = $this->adminRequest('GET', $path, $login)->assertOk();
            foreach (['Private experience sentinel.', 'private/identity-sentinel.pdf', 'https://private.example.test/identity'] as $private) {
                $this->assertStringNotContainsString($private, $response->getContent());
            }
        }
        $this->adminRequest('GET', 'creator-applications?search='.$application->id.'&status=pending&review_state=unassigned', $login)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->mutate($login, 'creator-applications', $application, 'review')->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.review_state', 'under_review');
        $this->mutate($login, 'creator-applications', $application, 'review')->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'creator_application.reviewed')->count());
        $this->adminRequest('GET', 'creator-applications/statistics', $login)->assertOk()->assertJsonPath('data.by_status.pending', 1)->assertJsonPath('data.under_review', 1);
        $response = $this->adminRequest('GET', 'creator-applications/'.$application->id, $login)->assertOk()->assertJsonPath('data.experience', 'Private experience sentinel.');
        $this->assertStringNotContainsString('identity-sentinel.pdf', $response->getContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertNull($application->fresh()->reviewed_by);
        foreach (['search=private-text', 'status=under_review', 'per_page=101', 'sort_by=evidence', 'from=2026-12-06&to=2026-12-05'] as $query) {
            $this->adminRequest('GET', 'creator-applications?'.$query, $login)->assertUnprocessable();
        }
    }

    public function test_approval_creates_only_one_profile_and_deduplicates_receipts_and_notices(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $application = $this->application();
        $this->mutate($login, 'creator-applications', $application, 'approve')->assertForbidden();
        $this->mutate($login, 'creator-applications', $application, 'review')->assertOk();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'creator-approve-001']);
        $first = $this->mutate($login, 'creator-applications', $application, 'approve')->assertOk()->assertJsonPath('data.status', 'approved');
        $this->mutate($login, 'creator-applications', $application, 'approve')->assertOk()->assertJsonPath('data.creator_profile_id', $first->json('data.creator_profile_id'));
        $this->mutate($login, 'creator-applications', $application, 'approve', ['reason' => 'Different valid approval reason.'])->assertConflict();
        $profile = CreatorProfile::findOrFail($first->json('data.creator_profile_id'));
        $this->assertSame($application->user->username, $profile->public_author_name);
        $this->assertNull($profile->professional_bio);
        $this->assertTrue(app(CreatorEligibility::class)->permits($profile));
        $this->assertSame(1, CreatorProfile::count());
        $this->assertSame(1, $application->user->notifications()->count());
        foreach (['books', 'products', 'purchases', 'subscriptions'] as $table) {
            $this->assertSame(0, DB::table($table)->count());
        }
        $this->adminRequest('GET', 'creator-applications/'.$application->id, $login)->assertOk()->assertJsonPath('data.experience', null);
        $this->assertSame($actor->id, $application->fresh()->reviewed_by);
        $this->adminRequest('GET', 'creator-applications/statistics', $login)->assertOk()->assertJsonPath('data.by_status.approved', 1)
            ->assertJsonPath('data.decisions_during_period', 1)->assertJsonPath('data.average_decision_seconds', 0);
    }

    public function test_ineligible_applicants_and_existing_profiles_cannot_be_approved(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        foreach ([['date_of_birth' => today()->subYears(17)->toDateString()], ['email_verified_at' => null],
            ['account_status' => 'banned'], ['account_status' => 'suspended'], ['account_status' => 'deactivated'], ['account_status' => 'pending_deletion']] as $fields) {
            $application = $this->application(['user_id' => User::factory()->create($fields)->id]);
            $this->mutate($login, 'creator-applications', $application, 'review')->assertOk();
            $this->mutate($login, 'creator-applications', $application, 'approve')->assertConflict();
            $this->assertSame('pending', $application->fresh()->status);
            $this->travel(61)->seconds();
        }
        foreach (['active', 'suspended', 'revoked'] as $status) {
            $profile = CreatorProfile::factory()->create(['status' => $status]);
            $application = $this->application(['user_id' => $profile->user_id]);
            $this->mutate($login, 'creator-applications', $application, 'review')->assertOk();
            $this->mutate($login, 'creator-applications', $application, 'approve')->assertConflict();
            $this->assertSame($status, $profile->fresh()->status);
            $this->travel(61)->seconds();
        }
        $this->assertFalse(app(CreatorEligibility::class)->accountEligible($actor));
        $this->assertFalse(app(CreatorEligibility::class)->accountEligible(User::factory()->make(['date_of_birth' => null])));
    }

    public function test_rejection_and_terminal_application_protection_preserve_the_regular_account(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $application = $this->application();
        $before = $application->user->getRawOriginal();
        $this->mutate($login, 'creator-applications', $application, 'review')->assertOk();
        $this->mutate($login, 'creator-applications', $application, 'reject')->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame($before, $application->user->fresh()->getRawOriginal());
        $this->assertSame(self::REASON, $application->fresh()->rejection_reason);
        foreach (['review', 'approve', 'reject'] as $operation) {
            $this->mutate($login, 'creator-applications', $application, $operation)->assertConflict();
        }
        $withdrawn = $this->application(['status' => 'withdrawn']);
        $this->mutate($login, 'creator-applications', $withdrawn, 'review')->assertConflict();
        $this->assertSame(0, CreatorProfile::count());
        $this->assertSame(0, DB::table('moderation_actions')->count());
    }

    public function test_creator_routes_eligibility_filters_and_lifecycle_remain_distinct(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $profile = CreatorProfile::factory()->create();
        foreach (['creators', 'creators/statistics', 'creators/'.$profile->id, 'creators/'.$profile->id.'/activity-summary', 'creators/'.$profile->id.'/history'] as $path) {
            $this->adminRequest('GET', $path, $login)->assertOk();
        }
        $this->adminRequest('GET', 'creators?search='.$profile->id.'&eligibility=eligible', $login)->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.commercially_eligible', true);
        $this->mutate($login, 'creators', $profile, 'suspend')->assertOk()->assertJsonPath('data.commercially_eligible', false);
        $this->mutate($login, 'creators', $profile, 'suspend')->assertOk();
        $this->assertSame(1, $profile->user->notifications()->count());
        $profile->user->forceFill(['account_status' => 'banned'])->save();
        $this->mutate($login, 'creators', $profile, 'restore')->assertConflict();
        $profile->user->forceFill(['account_status' => 'active'])->save();
        $this->assertFalse(app(CreatorEligibility::class)->permits($profile->fresh()));
        $this->mutate($login, 'creators', $profile, 'restore')->assertOk()->assertJsonPath('data.commercially_eligible', true);
        ModerationAction::forceCreate(['target_type' => 'user', 'target_id' => $profile->user_id, 'action_type' => 'suspend_account', 'reason' => self::REASON,
            'status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addDay()]);
        $this->assertFalse(app(CreatorEligibility::class)->permits($profile->fresh()));
        $this->adminRequest('GET', 'creators?eligibility=ineligible', $login)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->adminRequest('GET', 'creators/statistics', $login)->assertOk()->assertJsonPath('data.by_status.active', 1)->assertJsonPath('data.commercially_eligible', 0);
    }

    public function test_revocation_and_cached_retries_require_single_use_proof_and_cannot_be_restored(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $profile = CreatorProfile::factory()->create();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'creator-revoke-001']);
        $this->mutate($login, 'creators', $profile, 'revoke')->assertForbidden()->assertJsonPath('code', 'REAUTHENTICATION_REQUIRED');
        $this->reauth($login, $codes[1])->assertOk();
        $this->mutate($login, 'creators', $profile, 'revoke')->assertOk()->assertJsonPath('data.status', 'revoked');
        $this->mutate($login, 'creators', $profile, 'revoke')->assertForbidden();
        $this->reauth($login, $codes[2])->assertOk();
        $this->mutate($login, 'creators', $profile, 'revoke')->assertOk();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'creator-restore-001']);
        $this->mutate($login, 'creators', $profile, 'restore')->assertConflict();
        $this->assertSame(1, AuditLog::where('action', 'creator.revoked')->count());
        $this->assertSame(1, $profile->user->notifications()->count());
    }

    public function test_activity_counts_and_lifecycle_preserve_books_versions_and_purchases(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $profile = CreatorProfile::factory()->create();
        $book = Book::factory()->create(['creator_profile_id' => $profile->id, 'source_manifest' => ['private-source-sentinel']]);
        $chapter = BookChapter::factory()->create(['book_id' => $book->id, 'content' => 'Private chapter sentinel.']);
        $product = Product::factory()->create(['creator_profile_id' => $profile->id, 'book_id' => $book->id, 'status' => 'published']);
        $version = ProductVersion::factory()->approved()->create(['product_id' => $product->id]);
        $purchase = Purchase::factory()->create(['product_version_id' => $version->id]);
        $rows = [$book, $chapter, $product, $version, $purchase];
        $before = array_map(fn ($model) => $model->fresh()->getRawOriginal(), $rows);
        $response = $this->adminRequest('GET', 'creators/'.$profile->id.'/activity-summary', $login)->assertOk()
            ->assertJsonPath('data.books', 1)->assertJsonPath('data.products', 1)->assertJsonPath('data.approved_versions', 1)
            ->assertJsonPath('data.demo_commerce.retained_purchases', 1)->assertJsonPath('data.real_revenue', null);
        foreach (['private-source-sentinel', $chapter->content, 'buyer_id', 'storage_path'] as $private) {
            $this->assertStringNotContainsString($private, $response->getContent());
        }
        $this->mutate($login, 'creators', $profile, 'suspend')->assertOk();
        $this->reauth($login, $codes[1])->assertOk();
        $this->mutate($login, 'creators', $profile, 'revoke')->assertOk();
        $this->assertSame($before, array_map(fn ($model) => $model->fresh()->getRawOriginal(), $rows));
    }

    public function test_mandatory_audit_failures_block_disclosure_and_roll_back_profile_creation(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $application = $this->application();
        $this->mutate($login, 'creator-applications', $application, 'review')->assertOk();
        AuditLog::creating(fn () => throw new \RuntimeException('Synthetic creator audit failure'));
        try {
            $response = $this->adminRequest('GET', 'creator-applications/'.$application->id, $login)->assertStatus(500);
            $this->assertStringNotContainsString($application->experience, $response->getContent());
            $this->mutate($login, 'creator-applications', $application, 'approve')->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertSame(0, CreatorProfile::count());
        $this->assertSame('pending', $application->fresh()->status);
        $this->assertSame(0, $application->user->notifications()->count());
    }

    public function test_auth_permissions_csrf_and_input_allowlists_are_preserved(): void
    {
        $this->adminRequest('GET', 'creators')->assertUnauthorized();
        [$ordinary, , $ordinaryCodes] = $this->createAdminWithTotp();
        $ordinaryLogin = $this->authenticate($ordinary, $ordinaryCodes[0]);
        $this->adminRequest('GET', 'creators', $ordinaryLogin)->assertForbidden();
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $pending = $this->beginLogin($actor);
        $this->adminRequest('GET', 'creator-applications', $pending)->assertUnauthorized();
        $login = $this->verifyCode($pending, $codes[0])->assertOk();
        $application = $this->application();
        $this->mutate($ordinaryLogin, 'creator-applications', $application, 'review')->assertForbidden();
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->adminRequest('POST', 'creator-applications/'.$application->id.'/review')->assertStatus(419);
        $this->mutate($login, 'creator-applications', $application, 'review', ['user_id' => 999])->assertUnprocessable();
        $this->mutate($login, 'creator-applications', $application, 'review', ['reason' => '  '])->assertUnprocessable();
    }

    public function test_eligibility_queries_match_account_resolver_and_leap_day_age_classification(): void
    {
        $this->travelTo(Carbon::parse('2026-02-28 12:00:00'));
        $eligible = User::factory()->create(['date_of_birth' => '2008-02-29']);
        $unknown = User::factory()->make(['date_of_birth' => null]);
        $expired = User::factory()->create(['date_of_birth' => '2000-01-01', 'account_status' => 'suspended']);
        ModerationAction::forceCreate(['target_type' => 'user', 'target_id' => $expired->id, 'action_type' => 'suspend_account', 'reason' => self::REASON,
            'status' => 'active', 'starts_at' => now()->subDays(2), 'ends_at' => now()]);
        $resolver = app(CreatorEligibility::class);
        foreach ([$eligible, $unknown, $expired] as $user) {
            $this->assertSame($resolver->accountEligible($user), $resolver->eligibleUsers()->whereKey($user->id)->exists());
        }
        $this->assertTrue($resolver->accountEligible($eligible));
        $this->assertTrue($resolver->accountEligible($expired));
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::table('users')->where('id', $expired->id)->update(['date_of_birth' => '2000-01-01T00:00:00']);
            $this->assertFalse($resolver->accountEligible($expired->fresh()));
            $this->assertFalse($resolver->eligibleUsers()->whereKey($expired->id)->exists());
        }
    }

    public function test_real_account_restoration_does_not_restore_a_separately_suspended_creator(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $profile = CreatorProfile::factory()->create();
        $suspension = $this->adminRequest('POST', 'users/'.$profile->user_id.'/suspend', $login,
            ['reason' => self::REASON, 'duration_days' => 3])->assertOk()->json('data.moderation_action_id');
        $this->assertFalse(app(CreatorEligibility::class)->permits($profile->fresh()));
        $this->mutate($login, 'creators', $profile, 'restore')->assertConflict();
        $this->mutate($login, 'creators', $profile, 'suspend')->assertOk();
        $this->adminRequest('POST', 'users/'.$profile->user_id.'/restore', $login,
            ['reason' => self::REASON, 'moderation_action_id' => $suspension])->assertOk();
        $this->assertSame('suspended', $profile->fresh()->status);
        $this->assertFalse(app(CreatorEligibility::class)->permits($profile->fresh()));
        $this->mutate($login, 'creators', $profile, 'restore')->assertOk()->assertJsonPath('data.commercially_eligible', true);
    }

    public function test_revocation_audit_failure_rolls_back_status_proof_and_notifications(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $profile = CreatorProfile::factory()->create();
        $this->reauth($login, $codes[1])->assertOk();
        AuditLog::creating(fn () => throw new \RuntimeException('Synthetic revocation audit failure'));
        try {
            $this->mutate($login, 'creators', $profile, 'revoke')->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertSame('active', $profile->fresh()->status);
        $this->assertSame(0, $profile->user->notifications()->count());
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'creator-audit-revoke']);
        $this->mutate($login, 'creators', $profile, 'revoke')->assertOk();
        $this->mutate($login, 'creators', $profile, 'revoke')->assertForbidden();
    }

    public function test_orphaned_creator_attribution_is_retained_and_cannot_be_restored(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $login = $this->authenticate($actor, $codes[0]);
        $profile = CreatorProfile::factory()->create();
        $profile->user->delete();
        $this->assertNull($profile->fresh()->user_id);
        $this->adminRequest('GET', 'creators/'.$profile->id, $login)->assertOk()->assertJsonPath('data.commercially_eligible', false);
        $this->mutate($login, 'creators', $profile, 'restore')->assertConflict();
        $this->reauth($login, $codes[1])->assertOk();
        $this->mutate($login, 'creators', $profile, 'revoke')->assertOk();
        $this->assertDatabaseHas('creator_profiles', ['id' => $profile->id, 'status' => 'revoked']);
    }
}
