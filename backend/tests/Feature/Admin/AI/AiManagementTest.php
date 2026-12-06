<?php

namespace Tests\Feature\Admin\AI;

use App\Models\Account\User;
use App\Models\Account\UserSetting;
use App\Models\Admin\AuditLog;
use App\Models\Admin\SystemSetting;
use App\Models\AI\AiInsight;
use App\Models\AI\AiUsageLog;
use App\Models\Commerce\Plan;
use App\Services\AI\AiConfiguration;
use App\Services\AI\AiQuotaResolver;
use Carbon\CarbonImmutable;
use Database\Seeders\Core\PlanSeeder;
use Database\Seeders\Core\SystemSettingSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class AiManagementTest extends AdminAuthTestCase
{
    private const REASON = 'Authorized synthetic AI configuration adjustment.';

    private const SECRET = 'AIzaSyntheticSecretValue0000000000000';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PlanSeeder::class, SystemSettingSeeder::class]);
        config(['services.gemini.allowed_models' => ['gemini-fixture-v1'], 'services.gemini.key' => self::SECRET]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        Http::assertNothingSent();
        parent::tearDown();
    }

    private function login(): array
    {
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);

        return [$this->authenticate($actor, $codes[0]), $codes, $actor];
    }

    private function change($client, array $input, int $revision = 0, ?string $feature = null)
    {
        return $this->adminRequest('PATCH', $feature === null ? 'ai/settings' : 'ai/features/'.$feature, $client,
            $input + ['expected_revision' => $revision, 'reason' => self::REASON]);
    }

    private function user(): User
    {
        $user = User::factory()->create();
        UserSetting::forceCreate(['user_id' => $user->id, 'ai_consent_at' => now(), 'notification_preferences' => [], 'onboarding_state' => []]);

        return $user;
    }

    private function usage(User $user, array $attributes = []): AiUsageLog
    {
        return AiUsageLog::factory()->create($attributes + ['user_id' => $user->id, 'created_at' => now()->subMinute()]);
    }

    private function completeConfiguration(): array
    {
        return ['enabled' => true, 'requests_enabled' => true, 'provider' => 'gemini', 'model' => 'gemini-fixture-v1',
            'timeout_seconds' => 30, 'retry_attempts' => 0, 'max_input_chars' => 20000, 'max_output_tokens' => 1024];
    }

    public function test_all_ten_read_routes_are_private_safe_and_leave_usage_and_results_unchanged(): void
    {
        [$client] = $this->login();
        $user = $this->user();
        $usage = $this->usage($user, ['provider' => 'private-provider-sentinel', 'model' => 'private-model-sentinel',
            'feature_type' => 'private-feature-sentinel', 'error_code' => 'private-stacktrace-sentinel', 'status' => 'failed']);
        $insight = AiInsight::factory()->create(['user_id' => $user->id, 'result' => ['private' => 'Private prompt/result/source sentinel.']]);
        SystemSetting::create(['key' => 'ai.api_key', 'value' => self::SECRET]);
        $before = [$usage->fresh()->getRawOriginal(), $insight->fresh()->getRawOriginal()];
        foreach (['ai/overview', 'ai/statistics', 'ai/usage', 'ai/usage/'.$usage->id, 'ai/features', 'ai/features/progress_analysis',
            'ai/settings', 'ai/providers', 'ai/errors', 'ai/users/'.$user->id.'/usage'] as $path) {
            $response = $this->adminRequest('GET', $path, $client)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
            foreach ([self::SECRET, 'private-provider-sentinel', 'private-model-sentinel', 'private-feature-sentinel', 'private-stacktrace-sentinel',
                'Private prompt/result/source sentinel.', 'ai.api_key', $user->email] as $private) {
                $this->assertStringNotContainsString($private, $response->getContent());
            }
        }
        $this->assertSame($before, [$usage->fresh()->getRawOriginal(), $insight->fresh()->getRawOriginal()]);
        $this->assertFalse(SystemSetting::where('key', AiConfiguration::REVISION)->exists());
        $this->adminRequest('GET', 'ai/features/journey_to_book', $client)->assertNotFound();
    }

    public function test_configuration_is_allowlisted_and_requires_complete_explicit_execution_intent(): void
    {
        [$client, $codes] = $this->login();
        $this->change($client, ['enabled' => false])->assertForbidden();
        $this->reauth($client, $codes[1])->assertOk();
        foreach ([['api_key' => self::SECRET], ['provider_url' => 'https://private.invalid'], ['command' => 'untrusted'],
            ['provider' => 'unapproved'], ['model' => 'unapproved-model'], ['enabled' => 'true'], ['timeout_seconds' => 121],
            ['retry_attempts' => -1], ['requests_enabled' => true]] as $input) {
            $this->change($client, $input)->assertUnprocessable();
        }
        $this->change($client, $this->completeConfiguration())->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->change($client, $this->completeConfiguration())->assertOk()->assertJsonPath('data.revision', 1)
            ->assertJsonPath('data.execution_available', false)->assertJsonPath('data.provider_verification', 'not_performed');
        $this->assertFalse(SystemSetting::whereIn('key', ['api_key', 'ai.api_key', 'provider_url', 'command'])->exists());
        $this->assertSame(1, AuditLog::where('action', 'ai.settings.updated')->count());
    }

    public function test_model_registry_defaults_empty_and_never_infers_provider_health_or_credentials(): void
    {
        [$client, $codes] = $this->login();
        config(['services.gemini.allowed_models' => ['https://private.invalid', self::SECRET, 'gemini-fixture-v1', 'gemini-fixture-v1']]);
        $this->adminRequest('GET', 'ai/providers', $client)->assertOk()->assertJsonPath('data.providers.0.allowed_models', ['gemini-fixture-v1'])
            ->assertJsonPath('data.providers.0.verification', 'not_performed')->assertJsonPath('data.providers.0.execution_available', false);
        config(['services.gemini.allowed_models' => []]);
        $this->reauth($client, $codes[1])->assertOk();
        $this->change($client, $this->completeConfiguration())->assertUnprocessable();
        $this->adminRequest('GET', 'ai/providers', $client)->assertOk()->assertJsonPath('data.providers.0.allowed_models', []);
    }

    public function test_optional_configuration_can_be_cleared_as_json_null_without_changing_the_schema(): void
    {
        [$client, $codes] = $this->login();
        $this->reauth($client, $codes[1])->assertOk();
        $this->change($client, ['model' => 'gemini-fixture-v1', 'timeout_seconds' => 30])->assertOk();
        $this->reauth($client, $codes[2])->assertOk();
        $this->change($client, ['model' => null, 'timeout_seconds' => null], 1)->assertOk()
            ->assertJsonPath('data.settings.model', null)->assertJsonPath('data.settings.timeout_seconds', null);
        $this->assertSame('null', SystemSetting::where('key', 'ai.model')->first()->getRawOriginal('value'));
    }

    public function test_global_and_feature_disablement_override_subscription_allowances(): void
    {
        [$client, $codes] = $this->login();
        $user = $this->user();
        $this->reauth($client, $codes[1])->assertOk();
        $this->change($client, ['enabled' => true], 0, 'progress_analysis')->assertOk()->assertJsonPath('data.revision', 1);
        $quota = app(AiQuotaResolver::class)->resolve($user, 'progress_analysis');
        $this->assertTrue($quota['entitled']);
        $this->assertSame(3, $quota['configured_quota']);
        $this->assertSame('requests_disabled', $quota['denial_reason']);
        $this->reauth($client, $codes[2])->assertOk();
        $this->change($client, ['enabled' => false], 1)->assertOk();
        $this->assertSame('global_disabled', app(AiQuotaResolver::class)->resolve($user, 'progress_analysis')['denial_reason']);
        $this->reauth($client, $codes[3])->assertOk();
        $this->change($client, ['enabled' => true], 2)->assertOk();
        $this->reauth($client, $codes[4])->assertOk();
        $this->change($client, ['enabled' => false], 3, 'progress_analysis')->assertOk();
        $this->assertSame('feature_disabled', app(AiQuotaResolver::class)->resolve($user, 'progress_analysis')['denial_reason']);
    }

    public function test_fresh_proofs_revision_conflicts_and_receipt_replays_cannot_overwrite_later_configuration(): void
    {
        [$client, $codes] = $this->login();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'ai-settings-update-001']);
        $this->reauth($client, $codes[1])->assertOk();
        $this->change($client, ['timeout_seconds' => 30])->assertOk()->assertJsonPath('data.revision', 1);
        $this->change($client, ['timeout_seconds' => 30])->assertForbidden();
        $this->reauth($client, $codes[2])->assertOk();
        $this->change($client, ['timeout_seconds' => 30])->assertOk()->assertJsonPath('data.revision', 1);
        $this->reauth($client, $codes[3])->assertOk();
        $this->change($client, ['timeout_seconds' => 31])->assertConflict();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'ai-settings-update-002']);
        $this->change($client, ['timeout_seconds' => 31])->assertConflict();
        $this->change($client, ['timeout_seconds' => 31], 1)->assertOk()->assertJsonPath('data.revision', 2);
        $this->reauth($client, $codes[4])->assertOk();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'ai-settings-update-001']);
        $this->change($client, ['timeout_seconds' => 30])->assertConflict();
        $this->assertSame(31, SystemSetting::where('key', 'ai.timeout_seconds')->first()->value);
        $this->assertSame(2, AuditLog::where('action', 'ai.settings.updated')->count());
    }

    public function test_audit_failure_rolls_back_settings_revision_receipt_and_consumed_proof(): void
    {
        [$client, $codes] = $this->login();
        $this->reauth($client, $codes[1])->assertOk();
        $this->withServerVariables(['HTTP_IDEMPOTENCY_KEY' => 'ai-audit-rollback-001']);
        AuditLog::creating(fn () => throw new \RuntimeException('Synthetic AI audit failure.'));
        try {
            $this->change($client, ['timeout_seconds' => 30])->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertFalse(SystemSetting::whereIn('key', ['ai.timeout_seconds', AiConfiguration::REVISION])->exists());
        $this->assertSame(0, DB::table('content_moderation_requests')->where('target_type', 'ai_configuration')->count());
        $this->change($client, ['enabled' => true], 0, 'progress_analysis')->assertOk()->assertJsonPath('data.revision', 1);
    }

    public function test_legacy_invalid_values_are_sanitized_and_emergency_disablement_remains_possible(): void
    {
        [$client, $codes] = $this->login();
        SystemSetting::create(['key' => 'ai.model', 'value' => self::SECRET]);
        SystemSetting::where('key', 'ai.requests_enabled')->update(['value' => 'true']);
        $this->adminRequest('GET', 'ai/settings', $client)->assertOk()->assertJsonPath('data.settings.model', null);
        $this->reauth($client, $codes[1])->assertOk();
        $this->change($client, ['enabled' => false], 0, 'progress_analysis')->assertOk();
        $this->reauth($client, $codes[2])->assertOk();
        $response = $this->change($client, ['enabled' => false], 1)->assertOk();
        $this->assertStringNotContainsString(self::SECRET, $response->getContent());
        foreach (AuditLog::where('target_type', 'ai_configuration')->get() as $audit) {
            $this->assertStringNotContainsString(self::SECRET, json_encode([$audit->before_data, $audit->after_data]));
        }
        $this->reauth($client, $codes[3])->assertOk();
        $this->change($client, ['timeout_seconds' => 30, 'reason' => 'Do not persist '.self::SECRET])->assertUnprocessable();
    }

    public function test_metrics_keep_unknowns_and_partial_token_totals_explicit_and_costs_decimal_safe(): void
    {
        [$client] = $this->login();
        $user = $this->user();
        $this->usage($user, ['status' => 'completed', 'input_tokens' => 10, 'output_tokens' => 2, 'estimated_cost' => '0.100001', 'cost_currency' => 'USD', 'duration_ms' => 100]);
        $this->usage($user, ['status' => 'completed', 'input_tokens' => 5, 'output_tokens' => 3, 'estimated_cost' => '0.200002', 'cost_currency' => 'USD', 'duration_ms' => 300]);
        $this->usage($user, ['status' => 'failed', 'provider' => 'gemini', 'model' => 'gemini-fixture-v1', 'error_code' => 'http_429']);
        $this->usage($user, ['status' => 'completed', 'provider' => 'gemini', 'output_tokens' => 7, 'estimated_cost' => '0.000001', 'cost_currency' => 'JOD', 'duration_ms' => 200]);
        $this->usage($user);
        $this->adminRequest('GET', 'ai/statistics', $client)->assertOk()->assertJsonPath('data.summary.requests', 5)
            ->assertJsonPath('data.summary.completed', 3)->assertJsonPath('data.summary.failed', 1)->assertJsonPath('data.summary.pending', 1)
            ->assertJsonPath('data.summary.recorded_input_tokens', 15)->assertJsonPath('data.summary.recorded_output_tokens', 12)
            ->assertJsonPath('data.summary.recorded_total_tokens', 20)->assertJsonPath('data.summary.unknown_total_token_requests', 3)
            ->assertJsonPath('data.summary.unknown_cost_requests', 2)->assertJsonPath('data.summary.average_recorded_duration_ms', 200)
            ->assertJsonPath('data.summary.estimated_costs.0.currency', 'JOD')->assertJsonPath('data.summary.estimated_costs.0.estimated_amount', '0.000001')
            ->assertJsonPath('data.summary.estimated_costs.1.currency', 'USD')->assertJsonPath('data.summary.estimated_costs.1.estimated_amount', '0.300003')
            ->assertJsonPath('data.summary.estimated_costs.1.is_synthetic', true)->assertJsonPath('data.summary.verified_invoices_available', false);
        $this->adminRequest('GET', 'ai/errors', $client)->assertOk()->assertJsonPath('data.categories.0.value', 'rate_limit');
    }

    public function test_empty_unknown_and_recorded_zero_metrics_are_not_conflated(): void
    {
        [$client] = $this->login();
        $this->adminRequest('GET', 'ai/overview', $client)->assertOk()->assertJsonPath('data.summary.requests', 0)
            ->assertJsonPath('data.summary.recorded_total_tokens', null)->assertJsonPath('data.summary.average_recorded_duration_ms', null);
        $user = $this->user();
        $this->usage($user, ['status' => 'failed']);
        $this->adminRequest('GET', 'ai/overview', $client)->assertOk()->assertJsonPath('data.summary.recorded_input_tokens', null)
            ->assertJsonPath('data.summary.unknown_input_requests', 1);
        $this->usage($user, ['status' => 'completed', 'input_tokens' => 0, 'output_tokens' => 0, 'estimated_cost' => '0.000000', 'cost_currency' => 'USD']);
        $this->adminRequest('GET', 'ai/overview', $client)->assertOk()->assertJsonPath('data.summary.recorded_total_tokens', 0)
            ->assertJsonPath('data.summary.estimated_costs.0.estimated_amount', '0.000000')->assertJsonPath('data.summary.unknown_cost_requests', 1);
    }

    public function test_filters_sorting_dates_and_safe_identifier_categories_match_real_records(): void
    {
        [$client] = $this->login();
        $user = $this->user();
        $target = $this->usage($user, ['feature_type' => 'writing_assistant', 'provider' => 'gemini', 'model' => 'gemini-fixture-v1', 'status' => 'failed']);
        $this->usage($user, ['provider' => 'GEMINI', 'model' => 'unrestricted-private-model', 'feature_type' => 'unknown_private', 'status' => 'COMPLETED']);
        $this->adminRequest('GET', 'ai/usage?search='.$target->id.'&feature=writing_assistant&provider=gemini&model=gemini-fixture-v1&status=failed&sort_by=created_at&sort_direction=asc', $client)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $target->id);
        $this->adminRequest('GET', 'ai/usage?provider=other&status=other', $client)->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.provider', 'other')->assertJsonPath('data.items.0.model', 'other');
        foreach (['per_page=101', 'search=private', 'provider=https://private.invalid', 'sort_by=error_code', 'from=2026-12-01', 'period=custom&from=2026-12-10&to=2026-12-01'] as $query) {
            $this->adminRequest('GET', 'ai/usage?'.$query, $client)->assertUnprocessable();
        }
        $this->adminRequest('GET', 'ai/statistics?period=last_7_days', $client)->assertOk()->assertJsonPath('data.summary.completed', 0);
    }

    public function test_user_scoping_and_shared_recap_observation_do_not_claim_consumption_or_remaining_quota(): void
    {
        [$client] = $this->login();
        $user = $this->user();
        $other = $this->user();
        $this->usage($user, ['feature_type' => 'weekly_recap', 'status' => 'completed', 'provider' => 'gemini']);
        $this->usage($user, ['feature_type' => 'monthly_recap', 'status' => 'failed']);
        $this->usage($other, ['feature_type' => 'weekly_recap', 'status' => 'completed', 'provider' => 'gemini']);
        $response = $this->adminRequest('GET', 'ai/users/'.$user->id.'/usage?feature=progress_analysis', $client)->assertOk()
            ->assertJsonPath('data.pagination.total', 0)->assertJsonPath('data.quota_resolution.features.weekly_recap.configured_quota', 2)
            ->assertJsonPath('data.quota_resolution.features.weekly_recap.observed_usage.completed_non_synthetic', 1)
            ->assertJsonPath('data.quota_resolution.features.monthly_recap.observed_usage.failed', 1)
            ->assertJsonPath('data.quota_resolution.features.weekly_recap.remaining_quota', null)
            ->assertJsonPath('data.quota_resolution.features.weekly_recap.requests_allowed', false);
        $this->assertSame($response->json('data.quota_resolution.features.weekly_recap.observed_usage'), $response->json('data.quota_resolution.features.monthly_recap.observed_usage'));
    }

    public function test_frozen_paid_terms_expiration_minor_account_and_consent_boundaries_are_reused(): void
    {
        [$client, $codes] = $this->login();
        $user = $this->user();
        $this->reauth($client, $codes[1])->assertOk();
        $id = $this->adminRequest('POST', 'subscriptions', $client, ['user_id' => $user->id, 'plan_id' => Plan::where('slug', 'premium-monthly')->value('id'), 'reason' => self::REASON])->assertOk()->json('data.id');
        $subscription = $user->subscriptions()->findOrFail($id);
        $original = $subscription->getRawOriginal();
        $this->reauth($client, $codes[2])->assertOk();
        $this->change($client, ['enabled' => true], 0, 'progress_analysis')->assertOk();
        $this->reauth($client, $codes[3])->assertOk();
        $this->change($client, $this->completeConfiguration(), 1)->assertOk();
        $quota = app(AiQuotaResolver::class)->resolve($user, 'progress_analysis');
        $this->assertSame(30, $quota['configured_quota']);
        $this->assertSame('quota_accounting_not_implemented', $quota['denial_reason']);
        $this->assertNull($quota['remaining_quota']);
        $this->assertSame($original, $subscription->fresh()->getRawOriginal());
        $this->travelTo($subscription->ends_at);
        $this->assertSame(3, app(AiQuotaResolver::class)->resolve($user, 'progress_analysis')['configured_quota']);
        $user->forceFill(['account_status' => 'suspended'])->save();
        $this->assertSame('account_ineligible', app(AiQuotaResolver::class)->resolve($user, 'progress_analysis')['denial_reason']);
        $user->forceFill(['account_status' => 'active', 'date_of_birth' => today()->subYears(15)])->save();
        $this->assertSame(0, app(AiQuotaResolver::class)->resolve($user, 'progress_analysis')['configured_quota']);
        $adult = User::factory()->create();
        $this->assertSame('consent_required', app(AiQuotaResolver::class)->resolve($adult, 'progress_analysis')['denial_reason']);
    }

    public function test_month_observations_use_platform_calendar_bounds_and_never_count_failed_as_consumption(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01T00:00:00+03:00'));
        $user = $this->user();
        $this->usage($user, ['created_at' => CarbonImmutable::parse('2026-11-30T20:59:59Z'), 'provider' => 'gemini', 'status' => 'completed']);
        $this->usage($user, ['created_at' => CarbonImmutable::parse('2026-11-30T21:00:00Z'), 'provider' => 'gemini', 'status' => 'failed']);
        $quota = app(AiQuotaResolver::class)->resolve($user, 'progress_analysis');
        $this->assertSame(0, $quota['observed_usage']['completed_non_synthetic']);
        $this->assertSame(1, $quota['observed_usage']['failed']);
        $this->assertNull($quota['remaining_quota']);
    }

    public function test_unique_logical_request_ids_prevent_duplicate_rows_without_rewriting_usage(): void
    {
        $user = $this->user();
        $row = $this->usage($user);
        try {
            $this->usage($user, ['request_id' => $row->request_id]);
            $this->fail('Duplicate logical request bypassed its database constraint.');
        } catch (QueryException $error) {
            $this->assertSame('23000', $error->errorInfo[0]);
        }
        $this->assertSame(1, AiUsageLog::where('request_id', $row->request_id)->count());
    }

    public function test_authentication_permissions_pending_totp_and_csrf_remain_enforced(): void
    {
        $this->adminRequest('GET', 'ai/overview')->assertUnauthorized();
        [$ordinary, , $ordinaryCodes] = $this->createAdminWithTotp();
        $ordinaryClient = $this->authenticate($ordinary, $ordinaryCodes[0]);
        $user = $this->user();
        $this->adminRequest('GET', 'ai/usage', $ordinaryClient)->assertForbidden();
        $this->adminRequest('GET', 'ai/users/'.$user->id.'/usage', $ordinaryClient)->assertForbidden();
        [$actor, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $pending = $this->beginLogin($actor);
        $this->adminRequest('GET', 'ai/settings', $pending)->assertUnauthorized();
        $this->verifyCode($pending, $codes[0])->assertOk();
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->adminRequest('PATCH', 'ai/settings')->assertStatus(419);
    }
}
