<?php

use App\Http\Controllers\User\AuthController;
use App\Http\Controllers\User\GoogleController;
use App\Http\Controllers\User\RecoveryController;
use App\Http\Controllers\User\SessionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:user-auth-read')->group(function () {
    Route::get('/csrf-token', fn (Request $request) => response()->json(['data' => ['csrf_token' => $request->session()->token()]])->header('Cache-Control', 'no-store, private'));
});
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:user-register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:user-login');
Route::post('/google/redirect', [GoogleController::class, 'redirect'])->middleware('throttle:user-login')->block(10, 10);
Route::get('/google/callback', [GoogleController::class, 'callback'])->middleware('throttle:user-auth-read')->block(10, 10);
Route::get('/google/pending', [GoogleController::class, 'pending'])->middleware('throttle:user-auth-read');
Route::post('/google/complete', [GoogleController::class, 'complete'])->middleware('throttle:user-register')->block(10, 10);
Route::middleware(['auth:web', 'user.access'])->group(function () {
    Route::get('/google/connection', [GoogleController::class, 'connection']);
    Route::post('/google/disconnect', [GoogleController::class, 'disconnect'])->middleware('throttle:user-login')->block(10, 10);
    Route::get('/sessions', [SessionController::class, 'index']);
    Route::post('/sessions/revoke-others', [SessionController::class, 'others'])->middleware('throttle:user-login')->block(10, 10);
    Route::post('/sessions/{id}/revoke', [SessionController::class, 'revoke'])->whereUuid('id')->middleware('throttle:user-login')->block(10, 10);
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
