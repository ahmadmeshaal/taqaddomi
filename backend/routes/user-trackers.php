<?php

use App\Http\Controllers\User\JourneyController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:user-auth-read')->group(function () {
    Route::get('/trackers/{id}', [JourneyController::class, 'show'])->whereNumber('id')->name('show');
    Route::get('/profiles/{username}/trackers', [JourneyController::class, 'profile'])->name('profile');
});
Route::middleware(['auth:web', 'user.access', 'throttle:user-auth-read'])->group(function () {
    Route::get('/trackers', [JourneyController::class, 'index'])->name('index');
    Route::get('/tracker-tags', [JourneyController::class, 'tags'])->name('tags');
    Route::middleware('throttle:user-profile-write')->group(function () {
        Route::post('/trackers', [JourneyController::class, 'create'])->name('create');
        Route::patch('/trackers/{id}', [JourneyController::class, 'update'])->whereNumber('id')->name('update');
        Route::post('/trackers/{id}/{action}', [JourneyController::class, 'transition'])->whereNumber('id')
            ->whereIn('action', ['complete', 'reopen', 'archive', 'restore'])->name('transition');
    });
});
