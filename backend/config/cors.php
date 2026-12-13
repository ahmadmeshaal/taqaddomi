<?php

$configuredOrigins = [
    env('FRONTEND_URL', 'http://localhost:5173'),
    ...explode(',', (string) env('ADMIN_FRONTEND_ORIGINS', '')),
];
$allowedOrigins = array_values(array_unique(array_filter(array_map('trim', $configuredOrigins),
    static fn (string $origin): bool => preg_match('~^https?://[a-z0-9.-]+(?::[0-9]+)?$~iD', $origin) === 1)));

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => $allowedOrigins,
    'allowed_origins_patterns' => [],
    'allowed_headers' => [
        'Accept', 'Authorization', 'Content-Type', 'Idempotency-Key', 'X-CSRF-TOKEN',
        'X-Request-ID', 'X-Requested-With', 'X-XSRF-TOKEN',
    ],
    'exposed_headers' => ['Retry-After'],
    'max_age' => 0,
    'supports_credentials' => true,
];
