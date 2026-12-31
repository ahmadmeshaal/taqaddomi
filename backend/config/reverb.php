<?php

return [
    'apps' => [
        'provider' => 'config',
        'apps' => [[
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => config('broadcasting.connections.reverb.options'),
            'allowed_origins' => array_filter(array_map('trim', explode(',', env('REVERB_ALLOWED_ORIGINS', 'localhost,127.0.0.1')))),
            'ping_interval' => 60,
            'activity_timeout' => 30,
            'max_message_size' => 10_000,
            'accept_client_events_from' => 'none',
        ]],
    ],
];
