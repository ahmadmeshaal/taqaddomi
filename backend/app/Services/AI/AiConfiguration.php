<?php

namespace App\Services\AI;

use App\Models\Admin\SystemSetting;
use App\Services\AI\Providers\GeminiAdapter;

class AiConfiguration
{
    public const FEATURES = ['progress_analysis' => 'ai_progress_analysis', 'writing_assistant' => 'ai_writing',
        'weekly_recap' => 'ai_recaps', 'monthly_recap' => 'ai_recaps'];

    public const KEYS = ['enabled' => 'features.ai.enabled', 'requests_enabled' => 'ai.requests_enabled', 'provider' => 'ai.provider',
        'model' => 'ai.model', 'timeout_seconds' => 'ai.timeout_seconds', 'retry_attempts' => 'ai.retry_attempts',
        'max_input_chars' => 'ai.max_input_chars', 'max_output_tokens' => 'ai.max_output_tokens'];

    public const BOUNDS = ['timeout_seconds' => [1, 120], 'retry_attempts' => [0, 3], 'max_input_chars' => [1, 100000], 'max_output_tokens' => [1, 8192]];

    public const REVISION = 'ai.configuration.revision';

    public function featureKey(string $feature): string
    {
        abort_unless(isset(self::FEATURES[$feature]), 404);

        return 'ai.features.'.$feature.'.enabled';
    }

    public function models(): array
    {
        return app(GeminiAdapter::class)->models();
    }

    public function valid(string $field, mixed $value): bool
    {
        if (in_array($field, ['enabled', 'requests_enabled'], true)) {
            return is_bool($value);
        }
        if ($field === 'provider') {
            return $value === app(GeminiAdapter::class)->identifier();
        }
        if ($field === 'model') {
            return $value === null || in_array($value, $this->models(), true);
        }
        if (isset(self::BOUNDS[$field])) {
            return $value === null || (is_int($value) && $value >= self::BOUNDS[$field][0] && $value <= self::BOUNDS[$field][1]);
        }

        return false;
    }

    public function read(): array
    {
        $keys = [...array_values(self::KEYS), self::REVISION, ...array_map(fn ($feature) => $this->featureKey($feature), array_keys(self::FEATURES))];
        $rows = SystemSetting::whereIn('key', $keys)->get()->keyBy('key');
        $settings = [];
        $invalid = [];
        foreach (self::KEYS as $field => $key) {
            $value = $rows->get($key)?->value;
            if ($rows->has($key) && ! $this->valid($field, $value)) {
                $invalid[] = $field;
                $value = null;
            }
            $settings[$field] = $value;
        }
        $features = [];
        foreach (self::FEATURES as $feature => $quota) {
            $row = $rows->get($this->featureKey($feature));
            $features[$feature] = ['enabled' => $row?->value === true, 'configured' => $row !== null, 'quota_key' => $quota];
            if ($row && ! is_bool($row->value)) {
                $invalid[] = 'features.'.$feature;
            }
        }
        $revision = $rows->has(self::REVISION) ? $rows->get(self::REVISION)->value : 0;
        if (! is_int($revision) || $revision < 0) {
            $revision = null;
            $invalid[] = 'revision';
        }

        return ['revision' => $revision, 'settings' => $settings, 'features' => $features, 'invalid_fields' => $invalid,
            'execution_available' => false, 'provider_verification' => 'not_performed'];
    }

    public function providers(): array
    {
        return [['identifier' => app(GeminiAdapter::class)->identifier(), 'allowed_models' => $this->models(),
            'adapter_capability' => 'configuration_metadata_only', 'verification' => 'not_performed', 'execution_available' => false]];
    }

    public function executionConfigured(array $configuration): bool
    {
        $settings = $configuration['settings'];

        return $configuration['invalid_fields'] === [] && $settings['provider'] !== null && $settings['model'] !== null
            && count(array_filter(array_keys(self::BOUNDS), fn ($field) => $settings[$field] === null)) === 0;
    }

    public function unavailableCapabilities(): array
    {
        return [['name' => 'Journey to Book', 'usage_identifier' => null, 'quota' => null,
            'available' => false, 'reason' => 'NO_APPROVED_USAGE_IDENTIFIER_OR_QUOTA']];
    }
}
