<?php

use App\Http\Controllers\Admin\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\TwoFactorController;

Route::get('/csrf-token', function (Request $request) {
    return response()->json([
        'success' => true,
        'data' => [
            'csrf_token' => $request->session()->token(),
        ],
    ])->header('Cache-Control', 'no-store');
})->name('csrf-token');



Route::prefix('auth')->name('auth.')->group(function () {

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:20,15')
        ->name('login');
});



Route::prefix('auth')->name('auth.')->group(function () {

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:20,15')
        ->block(10, 10)
        ->name('login');

    Route::post('/2fa/verify', [TwoFactorController::class, 'verify'])
        ->middleware('throttle:20,15')
        ->block(10, 10)
        ->name('2fa.verify');
});


// Protected routes for authenticated administrators
Route::middleware('admin.auth')->group(function () {

    Route::get('/auth/me', function (Request $request) {

        $admin = $request->user('admin');

        return response()->json([
            'success' => true,
            'data' => [
                'authenticated' => true,
                'admin' => $admin->only([
                    'id',
                    'full_name',
                    'username',
                    'email',
                    'role',
                ]),
            ],
        ])->header('Cache-Control', 'no-store');
    })->name('auth.me');
});
