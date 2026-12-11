<?php

use App\Http\Controllers\User\AuthController;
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
