<?php

use App\Http\Middleware\UserSessionAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/user/auth')->middleware(UserSessionAccess::class)->name('user.auth.')->group(base_path('routes/user.php'));
Route::prefix('api/v1/user')->middleware(UserSessionAccess::class)->name('user.profile.')->group(base_path('routes/user-profile.php'));
Route::prefix('api/v1/user')->middleware(UserSessionAccess::class)->name('user.trackers.')->group(base_path('routes/user-trackers.php'));

Route::get('/', function () {
    return response()->json([
        'success' => true,
        'message' => 'Taqaddomi API.',
    ]);
});
