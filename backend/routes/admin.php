<?php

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
