<?php

return [
    'frontend_url' => env('USER_FRONTEND_URL', env('APP_URL', 'http://localhost:8000')),
    'deletion_cancellation_days' => max(1, (int) env('USER_DELETION_CANCELLATION_DAYS', 30)),
];
