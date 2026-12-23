<?php

use App\Http\Controllers\User\JourneyCalendarController;
use App\Http\Controllers\User\JourneyController;
use App\Http\Controllers\User\JourneyEntryController;
use App\Http\Controllers\User\JourneyOverviewController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:user-auth-read')->group(function () {
    Route::get('/trackers/{id}/calendar', JourneyCalendarController::class)->whereNumber('id')->name('calendar');
    Route::get('/trackers/{id}', [JourneyController::class, 'show'])->whereNumber('id')->name('show');
    Route::get('/profiles/{username}/progress', [JourneyOverviewController::class, 'profile'])->name('progress.public');
    Route::get('/profiles/{username}/trackers', [JourneyController::class, 'profile'])->name('profile');
});
Route::middleware(['auth:web', 'user.access', 'throttle:user-auth-read'])->group(function () {
    Route::get('/trackers', [JourneyController::class, 'index'])->name('index');
    Route::get('/dashboard/week', [JourneyOverviewController::class, 'week'])->name('dashboard.week');
    Route::get('/dashboard/focus', [JourneyOverviewController::class, 'focus'])->name('dashboard.focus');
    Route::get('/me/progress', [JourneyOverviewController::class, 'profile'])->name('progress.own');
    Route::get('/tracker-tags', [JourneyController::class, 'tags'])->name('tags');
    Route::middleware('throttle:user-profile-write')->group(function () {
        Route::post('/trackers', [JourneyController::class, 'create'])->name('create');
        Route::patch('/trackers/{id}', [JourneyController::class, 'update'])->whereNumber('id')->name('update');
        Route::post('/trackers/{id}/{action}', [JourneyController::class, 'transition'])->whereNumber('id')
            ->whereIn('action', ['complete', 'reopen', 'archive', 'restore'])->name('transition');
    });
});

Route::prefix('/trackers/{id}/entries')->where(['id' => '[0-9]+'])->as('entries.')->group(function () {
    Route::middleware('throttle:user-auth-read')->group(function () {
        Route::get('/', [JourneyEntryController::class, 'index'])->name('index');
        Route::get('/{entry}', [JourneyEntryController::class, 'show'])->whereNumber('entry')->name('show');
        Route::get('/{entry}/media/{attachment}', [JourneyEntryController::class, 'media'])
            ->whereNumber(['entry', 'attachment'])->name('media');
    });
    Route::middleware(['auth:web', 'user.access', 'throttle:user-profile-write'])->group(function () {
        Route::post('/', [JourneyEntryController::class, 'store'])->name('store');
        Route::patch('/{entry}', [JourneyEntryController::class, 'update'])->whereNumber('entry')->name('update');
        Route::delete('/{entry}', [JourneyEntryController::class, 'destroy'])->whereNumber('entry')->name('destroy');
    });
});
