<?php

namespace App\Services\AI;

use App\Models\Account\User;
use App\Models\Account\UserSetting;
use App\Models\AI\AiUsageLog;
use App\Services\Admin\Dashboard\AnalyticsPeriod;
use App\Services\Commerce\SubscriptionEntitlements;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AiQuotaResolver
{
    public function resolve(User $user, string $feature): array
    {
        abort_unless(isset(AiConfiguration::FEATURES[$feature]), 404);

        return $this->all($user)['features'][$feature];
    }

    public function all(User $user): array
    {
        return DB::transaction(function () use ($user) {
            // Reuse the frozen-term/account resolver, including its owner lock.
            $entitlement = app(SubscriptionEntitlements::class)->resolve($user);
            $configuration = app(AiConfiguration::class)->read();
            $settings = $configuration['settings'];
            $consent = UserSetting::where('user_id', $user->id)->whereNotNull('ai_consent_at')->where('ai_consent_at', '<=', now())->exists();
            $now = CarbonImmutable::now(AnalyticsPeriod::platformTimezone());
            $start = $now->startOfMonth()->utc();
            $end = $now->startOfMonth()->addMonth()->utc();
            $rows = AiUsageLog::where('user_id', $user->id)->where('created_at', '>=', $start)->where('created_at', '<', $end)->where('created_at', '<=', $now->utc())
                ->select('feature_type', 'status')->selectRaw("CASE WHEN provider = 'synthetic' THEN 1 ELSE 0 END AS synthetic, COUNT(*) AS aggregate")
                ->groupBy('feature_type', 'status', 'synthetic')->get();
            $features = [];
            foreach (AiConfiguration::FEATURES as $feature => $quotaKey) {
                $quota = $entitlement['feature_limits'][$quotaKey]['limit'] ?? null;
                $members = $quotaKey === 'ai_recaps' ? ['weekly_recap', 'monthly_recap'] : [$feature];
                $observed = ['completed_non_synthetic' => 0, 'completed_synthetic' => 0, 'failed' => 0, 'pending' => 0, 'processing' => 0, 'other' => 0];
                foreach ($rows as $row) {
                    if (! in_array($row->feature_type, $members, true)) {
                        continue;
                    }
                    $key = $row->status === 'completed' ? ((int) $row->synthetic === 1 ? 'completed_synthetic' : 'completed_non_synthetic')
                        : (in_array($row->status, ['failed', 'pending', 'processing'], true) ? $row->status : 'other');
                    $observed[$key] += (int) $row->aggregate;
                }
                $configured = $settings['enabled'] === true && $configuration['features'][$feature]['enabled'];
                $reason = match (true) {
                    $settings['enabled'] !== true => 'global_disabled',
                    ! $configuration['features'][$feature]['enabled'] => 'feature_disabled',
                    ! $entitlement['features_enabled'] => 'account_ineligible',
                    ! $consent => 'consent_required',
                    ! is_int($quota) || $quota <= 0 => 'entitlement_denied',
                    $settings['requests_enabled'] !== true => 'requests_disabled',
                    ! app(AiConfiguration::class)->executionConfigured($configuration) => 'configuration_incomplete',
                    default => 'quota_accounting_not_implemented',
                };
                $features[$feature] = ['feature' => $feature, 'quota_key' => $quotaKey, 'configured_available' => $configured,
                    'entitled' => $entitlement['features_enabled'] && is_int($quota) && $quota > 0,
                    'configured_quota' => $quota, 'quota_period' => 'month', 'observed_usage' => $observed,
                    'remaining_quota' => null, 'requests_allowed' => false, 'denial_reason' => $reason,
                    'accounting' => 'observations_only_no_consumption_or_reservation'];
            }

            return ['effective_plan' => $entitlement['effective_plan'], 'entitlement_source' => $entitlement['source'], 'configuration_revision' => $configuration['revision'],
                'observation_period' => ['timezone' => $now->timezoneName, 'start_utc' => $start->toIso8601String(), 'end_exclusive_utc' => $end->toIso8601String()],
                'features' => $features, 'unavailable_capabilities' => app(AiConfiguration::class)->unavailableCapabilities()];
        }, 3);
    }
}
