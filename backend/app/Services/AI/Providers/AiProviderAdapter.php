<?php

namespace App\Services\AI\Providers;

/** Configuration metadata only. Provider invocation is deliberately not implemented. */
interface AiProviderAdapter
{
    public function identifier(): string;

    public function models(): array;
}
