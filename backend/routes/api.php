<?php

use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'success' => true,
        'message' => 'Taqaddomi API is running.',
        'version' => '1.0',
    ]);
});
