<?php

namespace App\Services\Admin;

use App\Models\Admin\AuditLog;
use App\Models\Admin\SystemSetting;
use App\Services\AI\AiConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class AiConfigurationService
{
    public function mutate(Request $request, ?string $feature = null): array
    {
        $configuration = app(AiConfiguration::class);
        if ($feature !== null) {
            $configuration->featureKey($feature);
        }
        $rules = ['reason' => ['required', 'string', 'min:10', 'max:1000'], 'expected_revision' => ['required', 'integer', 'min:0']];
        foreach ($feature === null ? array_keys(AiConfiguration::KEYS) : ['enabled'] as $field) {
            $rules[$field] = [$feature === null ? 'sometimes' : 'present'];
        }
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->all()), array_keys($rules)) || ! is_int($data['expected_revision']), 422);
        abort_if(preg_match('/(?:AIza[A-Za-z0-9_-]{20,}|sk-[A-Za-z0-9_-]{16,}|Bearer\s+\S+|BEGIN[^\r\n]*PRIVATE KEY)/i', $data['reason']), 422);
        $changes = array_diff_key($data, array_flip(['reason', 'expected_revision']));
        abort_if($changes === [], 422);
        foreach ($changes as $field => $value) {
            abort_unless($configuration->valid($field, $value), 422);
        }
        $key = $request->header('Idempotency-Key');
        abort_if($key !== null && ! preg_match('/^[A-Za-z0-9._-]{8,128}$/D', $key), 422);
        ksort($data);
        $hash = hash('sha256', json_encode([$feature, $data], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($request, $configuration, $feature, $data, $changes, $key, $hash) {
            $actor = app(AdminSessionService::class)->lockCurrentActor($request);
            Gate::forUser($actor)->authorize('ai.settings.manage');
            abort_unless($actor->hasTwoFactorEnabled(), 403);
            $sentinel = SystemSetting::firstOrCreate(['key' => AiConfiguration::REVISION], ['value' => 0]);
            $newSentinel = $sentinel->wasRecentlyCreated;
            $revision = SystemSetting::whereKey($sentinel->id)->lockForUpdate()->firstOrFail();
            abort_unless(is_int($revision->value) && $revision->value >= 0 && $revision->value < PHP_INT_MAX, 409);
            $before = $configuration->read();
            app(AdminSessionService::class)->consumeReauthentication($request);
            $scope = ['admin_id' => $actor->id, 'target_type' => 'ai_configuration', 'target_id' => 0, 'key_hash' => hash('sha256', $key ?? '')];
            if ($key !== null && $receipt = DB::table('content_moderation_requests')->where($scope)->first()) {
                abort_unless(hash_equals($receipt->request_hash, $hash), 409);
                $response = json_decode($receipt->response, true, flags: JSON_THROW_ON_ERROR);
                abort_unless(hash_equals($this->digest($before), $this->digest($response)), 409);

                return $response;
            }
            abort_unless($revision->value === $data['expected_revision'], 409);
            $candidate = $before;
            if ($feature === null) {
                $candidate['settings'] = array_replace($candidate['settings'], $changes);
                $candidate['invalid_fields'] = array_values(array_diff($candidate['invalid_fields'], array_keys($changes)));
            } else {
                $candidate['features'][$feature]['enabled'] = $changes['enabled'];
                $candidate['invalid_fields'] = array_values(array_diff($candidate['invalid_fields'], ['features.'.$feature]));
            }
            $disablingFeature = $feature !== null && $changes['enabled'] === false;
            abort_if(! $disablingFeature && $candidate['settings']['enabled'] === true && $candidate['settings']['requests_enabled'] === true
                && ! $configuration->executionConfigured($candidate), 422);
            $changed = $newSentinel;
            foreach ($changes as $field => $value) {
                $settingKey = $feature === null ? AiConfiguration::KEYS[$field] : $configuration->featureKey($feature);
                $row = SystemSetting::where('key', $settingKey)->lockForUpdate()->first();
                if (! $row || $row->value !== $value) {
                    $row ??= new SystemSetting(['key' => $settingKey]);
                    $row->forceFill(['updated_by' => $actor->id]);
                    if ($value === null) {
                        // Preserve JSON null inside the existing NOT NULL JSON column.
                        $row->setRawAttributes(array_replace($row->getAttributes(), ['value' => 'null']));
                    } else {
                        $row->value = $value;
                    }
                    $row->save();
                    $changed = true;
                }
            }
            if ($changed) {
                $revision->forceFill(['value' => $revision->value + 1, 'updated_by' => $actor->id])->save();
            }
            $after = $configuration->read();
            if ($changed) {
                AuditLog::forceCreate(['actor_id' => $actor->id, 'target_type' => 'ai_configuration', 'target_id' => 0,
                    'action' => $feature === null ? 'ai.settings.updated' : 'ai.feature.updated', 'before_data' => $before,
                    'after_data' => $after + ['changed_feature' => $feature], 'reason' => $data['reason'],
                    'request_id' => (string) Str::uuid(), 'occurred_at' => now()]);
            }
            if ($key !== null) {
                DB::table('content_moderation_requests')->insert($scope + ['request_hash' => $hash, 'response' => json_encode($after, JSON_THROW_ON_ERROR)]);
            }

            return $after;
        }, 3);
    }

    private function digest(array $state): string
    {
        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
    }
}
