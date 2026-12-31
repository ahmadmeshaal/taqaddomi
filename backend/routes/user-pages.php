<?php

use App\Http\Controllers\User\AuthController;
use App\Http\Controllers\User\NotificationController;
use App\Http\Controllers\User\PersonalDashboardController;
use App\Http\Controllers\User\TrackerController;
use App\Http\Controllers\Web\CommunityFeedController;
use App\Http\Controllers\Web\PostPageController;
use App\Http\Controllers\Web\PostInteractionController;
use App\Http\Controllers\Web\ProfilePageController;
use App\Http\Controllers\Web\SocialRelationshipController;
use App\Http\Controllers\Web\TrackerPageController;
use App\Http\Controllers\Web\UserPageController;
use Illuminate\Support\Facades\Route;

Route::post('/preferences', [UserPageController::class, 'preferences'])->middleware('throttle:user-profile-write')->name('preferences');
Route::view('/forgot-password', 'user.auth.recovery', ['mode' => 'forgot'])->name('forgot');
Route::view('/reset-password', 'user.auth.recovery', ['mode' => 'reset'])->name('reset');
Route::view('/verify-email', 'user.auth.recovery', ['mode' => 'verify'])->name('verify');
Route::view('/google/error', 'user.auth.google-error')->name('google-error');
Route::get('/google/complete', [UserPageController::class, 'google'])->name('google-complete');
Route::view('/account/recover', 'user.auth.restore')->middleware('guest:web')->name('recover');
Route::get('/login', [UserPageController::class, 'login'])->name('login');
Route::get('/register', [UserPageController::class, 'register'])->name('register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:user-login')->name('login.submit');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:user-register')->name('register.submit');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:web')->name('logout');

Route::get('/users/{username}', [ProfilePageController::class, 'publicProfile'])->middleware('throttle:user-auth-read')->name('public-profile');
Route::get('/trackers/{id}', [TrackerPageController::class, 'show'])->whereNumber('id')->middleware('throttle:user-auth-read')->name('public-tracker');
Route::get('/posts/{post}', [PostPageController::class, 'show'])->whereNumber('post')->middleware('throttle:user-auth-read')->name('posts.show');
Route::get('/posts/{post}/media/{attachment}', [PostPageController::class, 'media'])->whereNumber(['post', 'attachment'])
    ->middleware('throttle:user-auth-read')->name('posts.media');
Route::get('/posts/{post}/comments/{root}/replies', [PostPageController::class, 'show'])->whereNumber(['post', 'root'])
    ->middleware('throttle:user-auth-read')->name('posts.replies');

Route::middleware(['auth:web', 'user.access', 'throttle:user-auth-read'])->group(function () {
    Route::get('/app/saved-posts', [PostInteractionController::class, 'saved'])->name('posts.saved');
    Route::get('/app/posts/create', [PostPageController::class, 'compose'])->name('posts.create');
    Route::get('/app/posts/share/{entry}', [PostPageController::class, 'compose'])->whereNumber('entry')->name('posts.share');
    Route::get('/app/posts/{post}/edit', [PostPageController::class, 'edit'])->whereNumber('post')->name('posts.edit');
    Route::middleware('throttle:user-profile-write')->group(function () {
        Route::post('/app/posts', [PostPageController::class, 'store'])->name('posts.store');
        Route::post('/app/posts/share/{entry}', [PostPageController::class, 'store'])->whereNumber('entry')->name('posts.store-linked');
        Route::patch('/app/posts/{post}', [PostPageController::class, 'update'])->whereNumber('post')->name('posts.update');
        Route::delete('/app/posts/{post}', [PostPageController::class, 'remove'])->whereNumber('post')->name('posts.remove');
    });
    Route::prefix('/app/posts/{post}')->where(['post' => '[0-9]+', 'comment' => '[0-9]+', 'root' => '[0-9]+'])
        ->middleware('throttle:user-profile-write')->name('posts.')->group(function () {
            Route::post('/comments', [PostInteractionController::class, 'comment'])->name('comments.create');
            Route::post('/comments/{root}/replies', [PostInteractionController::class, 'comment'])->name('comments.reply');
            Route::patch('/comments/{comment}', [PostInteractionController::class, 'editComment'])->name('comments.edit');
            Route::delete('/comments/{comment}', [PostInteractionController::class, 'removeComment'])->name('comments.remove');
            Route::put('/reaction', [PostInteractionController::class, 'react'])->name('reaction.set');
            Route::delete('/reaction', [PostInteractionController::class, 'unreact'])->name('reaction.remove');
            Route::match(['put', 'delete'], '/save', [PostInteractionController::class, 'save'])->name('save');
            Route::post('/report', [PostInteractionController::class, 'report'])->name('report');
            Route::post('/comments/{comment}/report', [PostInteractionController::class, 'report'])->name('comments.report');
        });
    Route::get('/app/relationships/lookup', [SocialRelationshipController::class, 'lookup'])->name('relationships.lookup');
    Route::get('/app/relationships/trackers', [SocialRelationshipController::class, 'trackers'])->name('relationships.trackers');
    Route::get('/app/relationships/people/{username}', [SocialRelationshipController::class, 'person'])->name('relationships.person');
    Route::get('/app/relationships/{section?}', [SocialRelationshipController::class, 'index'])
        ->whereIn('section', ['followers', 'following', 'incoming', 'outgoing', 'blocked'])->name('relationships');
    Route::middleware('throttle:user-profile-write')->group(function () {
        Route::post('/app/relationships/people/{target}/{operation}', [SocialRelationshipController::class, 'change'])
            ->whereIn('operation', ['follow', 'unfollow', 'accept', 'reject', 'cancel', 'remove', 'block', 'unblock'])->name('relationships.change');
        Route::post('/app/relationships/trackers/{tracker}/{operation}', [SocialRelationshipController::class, 'tracker'])
            ->whereNumber('tracker')->whereIn('operation', ['follow', 'unfollow'])->name('relationships.tracker-change');
    });
    Route::get('/app/profile', [ProfilePageController::class, 'show'])->name('profile');
    Route::view('/change-password', 'user.auth.recovery', ['mode' => 'change'])->name('change');
    Route::get('/app/settings', [ProfilePageController::class, 'settings'])->name('settings');
    Route::get('/app/community-feed', CommunityFeedController::class)->name('community-feed');
    Route::get('/app/notifications', [NotificationController::class, 'page'])->name('notifications');
    Route::patch('/app/notifications/read-all', [NotificationController::class, 'readAll'])
        ->middleware('throttle:user-profile-write')->name('notifications.read-all');
    Route::patch('/app/notifications/{id}/read', [NotificationController::class, 'read'])
        ->whereUuid('id')->middleware('throttle:user-profile-write')->name('notifications.read');
    foreach (['messages' => 'Messages', 'insights-and-recap' => 'Insights and recap'] as $path => $title) {
        Route::view('/app/'.$path, 'user.unavailable', ['title' => $title])->name($path);
    }
    Route::get('/app/onboarding', [ProfilePageController::class, 'onboarding'])->name('onboarding');
    Route::get('/account/security', [UserPageController::class, 'security'])->name('security');
    Route::get('/app/add-entry', [TrackerController::class, 'index'])->name('add-entry');
    Route::prefix('app/my-trackers')->where(['id' => '[0-9]+', 'entry' => '[0-9]+'])->group(function () {
        Route::get('/', [TrackerController::class, 'index'])->name('trackers');
        Route::get('/{id}', [TrackerPageController::class, 'show'])->name('tracker');
        Route::middleware('throttle:user-profile-write')->group(function () {
            Route::post('/', [TrackerPageController::class, 'save'])->name('trackers.create');
            Route::patch('/{id}', [TrackerPageController::class, 'save'])->name('trackers.update');
            Route::post('/{id}/entries', [TrackerPageController::class, 'saveEntry'])->name('entries.create');
            Route::post('/{id}/check-in', [TrackerPageController::class, 'checkIn'])->name('check-in');
            Route::patch('/{id}/entries/{entry}', [TrackerPageController::class, 'saveEntry'])->name('entries.update');
            Route::delete('/{id}/entries/{entry}', [TrackerPageController::class, 'removeEntry'])->name('entries.remove');
            Route::post('/{id}/{action}', [TrackerPageController::class, 'transition'])->whereIn('action', ['archive', 'complete', 'restore', 'reopen'])->name('trackers.transition');
        });
    });
    Route::patch('/app/profile', [ProfilePageController::class, 'update'])->middleware('throttle:user-profile-write')->name('profile.update');
    Route::get('/app', [PersonalDashboardController::class, 'show'])->name('dashboard');
});
