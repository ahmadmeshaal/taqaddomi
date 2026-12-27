<?php

use App\Http\Middleware\UserSessionAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/user/auth')->middleware([UserSessionAccess::class, \App\Http\Middleware\UserPageLocale::class])->name('user.auth.')->group(base_path('routes/user.php'));
Route::prefix('api/v1/user')->middleware([UserSessionAccess::class, \App\Http\Middleware\UserPageLocale::class])->name('user.profile.')->group(base_path('routes/user-profile.php'));
Route::prefix('api/v1/user')->middleware([UserSessionAccess::class, \App\Http\Middleware\UserPageLocale::class])->name('user.trackers.')->group(base_path('routes/user-trackers.php'));

Route::middleware([UserSessionAccess::class, \App\Http\Middleware\UserPageLocale::class])->name('pages.')->group(base_path('routes/user-pages.php'));

Route::get('/', function (\Illuminate\Http\Request $request) {
    if ($request->acceptsHtml() && ! $request->acceptsAnyContentType() && ! $request->expectsJson()) {
        return $request->user('web') ? to_route('pages.dashboard') : view('user.landing');
    }

    return response()->json([
        'success' => true,
        'message' => 'Taqaddomi API.',
    ]);
})->middleware([UserSessionAccess::class, \App\Http\Middleware\UserPageLocale::class]);
