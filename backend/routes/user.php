<?php

use App\Http\Controllers\User\AuthController;
use App\Http\Controllers\User\RecoveryController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:user-auth-read')->group(function () {
    Route::get('/csrf-token', fn (Request $request) => response()->json(['data' => ['csrf_token' => $request->session()->token()]])->header('Cache-Control', 'no-store, private'));
});
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:user-register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:user-login');
Route::middleware(['auth:web', 'user.access'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:web');
Route::post('/forgot-password', [RecoveryController::class, 'forgot'])->middleware('throttle:user-email-actions');
Route::post('/reset-password/validate', [RecoveryController::class, 'validateReset'])->middleware('throttle:user-auth-read');
Route::post('/reset-password', [RecoveryController::class, 'reset'])->middleware('throttle:user-login');
Route::post('/verify-email', [RecoveryController::class, 'verify'])->middleware('throttle:user-auth-read');
Route::middleware(['auth:web', 'user.access'])->group(function () {
    Route::get('/verification-status', [RecoveryController::class, 'status']);
    Route::post('/verification-resend', [RecoveryController::class, 'resend'])->middleware('throttle:user-email-actions');
    Route::post('/change-password', [RecoveryController::class, 'change'])->middleware('throttle:user-login');
});
