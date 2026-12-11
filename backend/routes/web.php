<?php

use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/user/auth')->name('user.auth.')->group(base_path('routes/user.php'));

Route::get('/', function () {
    return response()->json([
        'success' => true,
        'message' => 'Taqaddomi API.',
    ]);
});
