<?php

use App\Http\Controllers\User\HabitProgressController;
use App\Http\Controllers\User\JourneyCalendarController;
use App\Http\Controllers\User\JourneyEntryController;
use App\Http\Controllers\User\PersonalAnalyticsController;
use App\Http\Controllers\User\PersonalDashboardController;
use App\Http\Controllers\User\TrackerController;
use App\Http\Controllers\User\TrackerReminderController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:user-auth-read')->group(function () {
    Route::get('/trackers/{id}/calendar', JourneyCalendarController::class)->whereNumber('id')->name('calendar');
    Route::get('/trackers/{id}', [TrackerController::class, 'show'])->whereNumber('id')->name('show');
    Route::get('/profiles/{username}/trackers', [TrackerController::class, 'profile'])->name('profile');
});
Route::middleware(['auth:web', 'user.access', 'throttle:user-auth-read'])->group(function () {
    Route::get('/dashboard', [PersonalDashboardController::class, 'show'])->name('dashboard');
    Route::get('/dashboard/activity', [PersonalDashboardController::class, 'activity'])->name('dashboard-activity');
    Route::get('/analytics', PersonalAnalyticsController::class)->name('analytics');
    Route::get('/trackers', [TrackerController::class, 'index'])->name('index');
    Route::get('/trackers/{id}/habit-progress', HabitProgressController::class)->whereNumber('id')->name('habit-progress');
    Route::get('/tracker-tags', [TrackerController::class, 'tags'])->name('tags');
    Route::get('/trackers/{id}/reminders', [TrackerReminderController::class, 'index'])->whereNumber('id')->name('reminders.index');
    Route::middleware('throttle:user-profile-write')->group(function () {
        Route::post('/trackers/{id}/reminders', [TrackerReminderController::class, 'save'])->whereNumber('id')->name('reminders.create');
        Route::put('/trackers/{id}/reminders/{reminder}', [TrackerReminderController::class, 'save'])
            ->whereNumber(['id', 'reminder'])->name('reminders.update');
        Route::delete('/trackers/{id}/reminders/{reminder}', [TrackerReminderController::class, 'remove'])
            ->whereNumber(['id', 'reminder'])->name('reminders.remove');
        Route::post('/trackers', [TrackerController::class, 'create'])->name('create');
        Route::post('/trackers/{id}/check-in', [JourneyEntryController::class, 'checkIn'])->whereNumber('id')->name('check-in');
        Route::patch('/trackers/{id}', [TrackerController::class, 'update'])->whereNumber('id')->name('update');
        Route::post('/trackers/{id}/{action}', [TrackerController::class, 'transition'])->whereNumber('id')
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
