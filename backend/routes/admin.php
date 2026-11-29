<?php

use App\Http\Controllers\Admin\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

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
