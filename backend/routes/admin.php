<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\TwoFactorController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/csrf-token', fn (Request $request) => response()->json([
    'success' => true,
    'data' => ['csrf_token' => $request->session()->token()],
]))->block(10, 10)->name('csrf-token');

Route::prefix('auth')->name('auth.')->group(function () {
    Route::middleware(['admin.auth:guest', 'throttle:20,15'])->group(function () {
        Route::post('/login', [AuthController::class, 'login'])->block(10, 10)->name('login');
        Route::post('/2fa/verify', [TwoFactorController::class, 'verify'])->block(10, 10)->name('2fa.verify');
    });

    Route::middleware('admin.auth')->group(function () {
        Route::get('/me', [AuthController::class, 'me'])->block(10, 10)->name('me');
        Route::post('/logout', [AuthController::class, 'logout'])->block(10, 10)->name('logout');
        Route::post('/reauth', [AuthController::class, 'reauthenticate'])
            ->middleware('throttle:20,15')->block(10, 10)->name('reauth');
    });
});
