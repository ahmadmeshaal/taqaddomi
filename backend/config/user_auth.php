<?php

return [
    'frontend_url' => env('USER_FRONTEND_URL', 'http://localhost:5173'),
    'deletion_cancellation_days' => max(1, (int) env('USER_DELETION_CANCELLATION_DAYS', 30)),
];
