<?php

namespace App\Services\AI\Providers;

class GeminiAdapter implements AiProviderAdapter
{
    public function identifier(): string
    {
        return 'gemini';
    }

    public function models(): array
    {
        $models = config('services.gemini.allowed_models', []);
        if (! is_array($models)) {
            return [];
        }

        return array_slice(array_values(array_unique(array_filter($models, fn ($model) => is_string($model)
            && preg_match('/^gemini-[a-z0-9][a-z0-9._-]{0,80}$/D', $model)))), 0, 50);
    }
}
