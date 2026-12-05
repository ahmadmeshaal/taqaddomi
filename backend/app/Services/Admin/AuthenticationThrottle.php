<?php

namespace App\Services\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;

class AuthenticationThrottle
{
    public static function limit(string $key): ?JsonResponse
    {
        if (! RateLimiter::tooManyAttempts($key, 5)) {
            return null;
        }

        $retry = max(1, RateLimiter::availableIn($key));
        return response()->json(['success' => false, 'message' => 'Too many authentication attempts.',
            'code' => 'TOO_MANY_REQUESTS', 'retry_after' => $retry], 429, ['Retry-After' => $retry]);
    }
}
