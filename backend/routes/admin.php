<?php

use App\Http\Controllers\Admin\AdminSessionController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\Dashboard\DashboardController;
use App\Http\Controllers\Admin\TwoFactorController;
use App\Services\Admin\Dashboard\DashboardAnalytics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/csrf-token', fn (Request $request) => response()->json([
    'success' => true,
    'data' => ['csrf_token' => $request->session()->token()],
]))->block(10, 10)->name('csrf-token');

Route::prefix('auth')->name('auth.')->group(function () {
    Route::middleware(['admin.auth:guest', 'throttle:20,15'])->group(function () {
        Route::post('/login', [AuthController::class, 'login'])->block(10, 10)->name('login');
        Route::post('/2fa/verify', [TwoFactorController::class, 'verify'])->block(10, 10)->name('2fa.verify');
    });

    Route::middleware(['admin.auth', 'throttle:admin-api'])->group(function () {
        Route::get('/me', [AuthController::class, 'me'])->block(10, 10)->name('me');
        Route::post('/logout', [AuthController::class, 'logout'])->block(10, 10)->name('logout');
        Route::post('/reauth', [AuthController::class, 'reauthenticate'])
            ->middleware('throttle:20,15')->block(10, 10)->name('reauth');

        Route::get('/permissions', [AuthController::class, 'permissions'])
            ->middleware('admin.permission:auth.permissions.view')->block(10, 10)->name('permissions');
        Route::get('/sessions', [AdminSessionController::class, 'index'])
            ->middleware('admin.permission:auth.sessions.view')->block(10, 10)->name('sessions.index');

        Route::middleware(['admin.permission:auth.sessions.revoke', 'throttle:admin-session-mutations', 'admin.reauth'])
            ->group(function () {
                Route::post('/sessions/revoke-others', [AdminSessionController::class, 'revokeOthers'])
                    ->block(10, 10)->name('sessions.revoke-others');
                Route::delete('/sessions/{session_ref}', [AdminSessionController::class, 'destroy'])
                    ->where('session_ref', '[a-f0-9]{64}')->block(10, 10)->name('sessions.destroy');
            });

        Route::prefix('2fa')->name('2fa.')->group(function () {
            Route::get('/status', [TwoFactorController::class, 'status'])
                ->middleware('admin.permission:auth.2fa.status')->block(10, 10)->name('status');
            Route::post('/recovery-codes/regenerate', [TwoFactorController::class, 'regenerateRecoveryCodes'])
                ->middleware(['admin.permission:auth.2fa.recovery_codes.regenerate', 'throttle:3,1440', 'admin.reauth'])
                ->block(10, 10)->name('recovery-codes.regenerate');
        });
    });
});

Route::prefix('dashboard')->name('dashboard.')
    ->middleware(['admin.auth', 'admin.permission:dashboard.view', 'throttle:admin-api', 'throttle:admin-dashboard'])
    ->group(function () {
        foreach (DashboardAnalytics::MODULE_PERMISSIONS as $module => $permissions) {
            $route = Route::get('/'.$module, [DashboardController::class, 'show'])
                ->defaults('module', $module)->block(10, 10)->name($module);
            if ($permissions !== []) {
                $route->middleware('admin.permission:'.implode(',', $permissions));
            }
        }
    });
