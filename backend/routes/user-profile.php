<?php

use App\Http\Controllers\User\AccountLifecycleController;
use App\Http\Controllers\User\NotificationController;
use App\Http\Controllers\User\PersonalExportController;
use App\Http\Controllers\User\ProfileController;
use App\Http\Controllers\User\ProfileImageController;
use App\Http\Controllers\User\UsernameController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Http\Request;

Route::get('/profiles/{username}', [ProfileController::class, 'publicProfile'])->middleware('throttle:user-auth-read');
Route::get('/profiles/{username}/images/{kind}', [ProfileImageController::class, 'show'])->middleware('throttle:user-auth-read');
Route::middleware('throttle:user-login')->group(function () {
    Route::post('/lifecycle/prove', [AccountLifecycleController::class, 'prove'])->block(10, 10);
    Route::get('/lifecycle/status', [AccountLifecycleController::class, 'status']);
    Route::post('/lifecycle/restore', [AccountLifecycleController::class, 'restore'])->block(10, 10);
});
Route::middleware(['auth:web', 'user.access', 'throttle:user-auth-read'])->group(function () {
    Route::post('/notifications/channel-auth', function (Request $request) {
        abort_unless(config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key'), 403);
        $request->validate(['channel_name' => ['required', 'regex:/^private-users\.\d+\.notifications\.\d+$/D'],
            'socket_id' => ['required', 'regex:/^\d+\.\d+$/D']]);

        return response()->json(Broadcast::auth($request))->header('Cache-Control', 'private, no-store');
    })->name('notifications.channel-auth');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unread'])->name('notifications.unread');
    Route::patch('/notifications/read-all', [NotificationController::class, 'readAll'])
        ->middleware('throttle:user-profile-write')->name('notifications.read-all');
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'read'])
        ->whereUuid('id')->middleware('throttle:user-profile-write')->name('notifications.read');
    Route::get('/me/profile', [ProfileController::class, 'show']);
    Route::patch('/me/profile', [ProfileController::class, 'update'])->middleware('throttle:user-profile-write');
    Route::get('/me/settings', [ProfileController::class, 'settings']);
    Route::patch('/me/settings', [ProfileController::class, 'updateSettings'])->middleware('throttle:user-profile-write');
    Route::post('/me/onboarding', [ProfileController::class, 'onboarding'])->middleware('throttle:user-profile-write');
    Route::patch('/me/interests', [ProfileController::class, 'interests'])->middleware('throttle:user-profile-write');
    Route::get('/categories', [ProfileController::class, 'categories']);
    Route::post('/me/images/{kind}', [ProfileImageController::class, 'upload'])->middleware('throttle:user-profile-write');
    Route::delete('/me/images/{kind}', [ProfileImageController::class, 'remove'])->middleware('throttle:user-profile-write');
    Route::post('/me/username', [UsernameController::class, 'update'])->middleware('throttle:user-login')->block(10, 10);
    Route::post('/me/lifecycle', [AccountLifecycleController::class, 'change'])->middleware('throttle:user-login')->block(10, 10);
    Route::get('/me/exports', [PersonalExportController::class, 'index']);
    Route::post('/me/exports', [PersonalExportController::class, 'store'])->middleware('throttle:user-login')->block(10, 10);
    Route::post('/me/exports/{id}/download', [PersonalExportController::class, 'download'])->whereNumber('id')->middleware('throttle:user-login')->block(10, 10);
});
