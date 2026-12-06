<?php

use App\Http\Controllers\Admin\AccountAppealController;
use App\Http\Controllers\Admin\AdminEnrollmentController;
use App\Http\Controllers\Admin\Administrators\AdministratorController;
use App\Http\Controllers\Admin\Administrators\AdministratorSessionController;
use App\Http\Controllers\Admin\AdminSessionController;
use App\Http\Controllers\Admin\AiManagementController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CommerceController;
use App\Http\Controllers\Admin\CreatorManagementController;
use App\Http\Controllers\Admin\Dashboard\DashboardController;
use App\Http\Controllers\Admin\MarketplaceController;
use App\Http\Controllers\Admin\NotificationManagementController;
use App\Http\Controllers\Admin\PlatformSettingsController;
use App\Http\Controllers\Admin\ReportManagementController;
use App\Http\Controllers\Admin\SecurityMonitoringController;
use App\Http\Controllers\Admin\SocialManagementController;
use App\Http\Controllers\Admin\TaxonomyController;
use App\Http\Controllers\Admin\TrackingManagementController;
use App\Http\Controllers\Admin\TwoFactorController;
use App\Http\Controllers\Admin\Users\UserManagementController;
use App\Http\Middleware\MonitorReportAccess;
use App\Services\Admin\Dashboard\DashboardAnalytics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('settings')->name('settings.')->middleware(['admin.auth', 'admin.permission:system_settings.view', 'throttle:admin-api'])->group(function () {
    foreach (['/' => 'index', '/groups' => 'groups', '/history' => 'history', '/{key}' => 'show'] as $path => $operation) {
        Route::get($path, [PlatformSettingsController::class, 'read'])->defaults('operation', $operation)->block(10, 10)->name($operation);
    }
    Route::patch('/{key}', [PlatformSettingsController::class, 'update'])
        ->middleware(['admin.permission:system_settings.manage', 'admin.reauth'])->block(10, 10)->name('update');
});

Route::prefix('system')->name('system.')->middleware(['admin.auth', 'admin.permission:system_settings.view', 'throttle:admin-api'])->group(function () {
    foreach (['status', 'capabilities'] as $operation) {
        Route::get('/'.$operation, [PlatformSettingsController::class, 'read'])->defaults('operation', $operation)->block(10, 10)->name($operation);
    }
});

Route::prefix('audit-logs')->name('audit-logs.')->middleware(['admin.auth', 'admin.permission:audit_logs.view', 'throttle:admin-api'])->group(function () {
    Route::get('/', [SecurityMonitoringController::class, 'read'])->defaults('operation', 'audit_list')->block(10, 10)->name('index');
    Route::get('/statistics', [SecurityMonitoringController::class, 'read'])->defaults('operation', 'audit_statistics')->block(10, 10)->name('statistics');
    Route::get('/{auditLog}', [SecurityMonitoringController::class, 'read'])->whereNumber('auditLog')->defaults('operation', 'audit_detail')->block(10, 10)->name('show');
});

Route::prefix('security-events')->name('security-events.')->middleware(['admin.auth', 'admin.permission:security_events.view', 'throttle:admin-api'])->group(function () {
    Route::get('/', [SecurityMonitoringController::class, 'read'])->defaults('operation', 'event_list')->block(10, 10)->name('index');
    Route::get('/statistics', [SecurityMonitoringController::class, 'read'])->defaults('operation', 'event_statistics')->block(10, 10)->name('statistics');
    Route::get('/{event}', [SecurityMonitoringController::class, 'read'])->whereNumber('event')->defaults('operation', 'event_detail')->block(10, 10)->name('show');
});

Route::prefix('security')->name('security.')->middleware(['admin.auth', 'throttle:admin-api'])->group(function () {
    Route::get('/overview', [SecurityMonitoringController::class, 'read'])->defaults('operation', 'overview')
        ->middleware('admin.permission:audit_logs.view,security_events.view')->block(10, 10)->name('overview');
    Route::get('/settings', [SecurityMonitoringController::class, 'read'])->defaults('operation', 'settings')
        ->middleware('admin.permission:security.settings.manage')->block(10, 10)->name('settings');
});

Route::prefix('notifications')->name('notifications.')->middleware(['admin.auth', 'admin.permission:notifications.view', 'throttle:admin-api'])->group(function () {
    Route::get('/', [NotificationManagementController::class, 'read'])->defaults('operation', 'notifications')->block(10, 10)->name('index');
    Route::get('/statistics', [NotificationManagementController::class, 'read'])->defaults('operation', 'notification_statistics')->block(10, 10)->name('statistics');
    Route::get('/broadcasts', [NotificationManagementController::class, 'read'])->defaults('operation', 'broadcasts')->block(10, 10)->name('broadcasts.index');
    Route::get('/broadcasts/{broadcast}', [NotificationManagementController::class, 'read'])->whereNumber('broadcast')->defaults('operation', 'broadcast')->block(10, 10)->name('broadcasts.show');
    Route::post('/broadcasts/preview', [NotificationManagementController::class, 'preview'])->middleware('admin.permission:notifications.broadcast')->block(10, 10)->name('broadcasts.preview');
    Route::post('/broadcasts', [NotificationManagementController::class, 'create'])->middleware(['admin.permission:notifications.broadcast', 'admin.reauth'])->block(10, 10)->name('broadcasts.create');
    Route::post('/broadcasts/{broadcast}/cancel', [NotificationManagementController::class, 'cancel'])->whereNumber('broadcast')
        ->middleware(['admin.permission:notifications.manage', 'admin.reauth'])->block(10, 10)->name('broadcasts.cancel');
    Route::get('/{notification}', [NotificationManagementController::class, 'read'])->whereUuid('notification')->defaults('operation', 'notification')->block(10, 10)->name('show');
});

Route::prefix('reminders')->name('reminders.')->middleware(['admin.auth', 'admin.permission:notifications.view', 'throttle:admin-api'])->group(function () {
    Route::get('/', [NotificationManagementController::class, 'read'])->defaults('operation', 'reminders')->block(10, 10)->name('index');
    Route::get('/statistics', [NotificationManagementController::class, 'read'])->defaults('operation', 'reminder_statistics')->block(10, 10)->name('statistics');
});

Route::prefix('ai')->name('ai.')->middleware(['admin.auth', 'throttle:admin-ai'])->group(function () {
    foreach (['overview' => 'overview', 'statistics' => 'statistics', 'usage' => 'usage', 'usage/{id}' => 'show',
        'features' => 'features', 'features/{feature}' => 'feature', 'settings' => 'settings', 'providers' => 'providers', 'errors' => 'errors', 'users/{id}/usage' => 'user'] as $path => $operation) {
        $permission = match ($operation) {
            'settings' => 'ai.settings.manage', 'usage', 'show', 'user' => 'ai.usage.view', default => 'ai.analytics.view'
        };
        $route = Route::get('/'.$path, [AiManagementController::class, 'read'])->whereNumber('id')->defaults('operation', $operation)
            ->middleware('admin.permission:'.$permission)->block(10, 10)->name($operation);
        if ($operation === 'user') {
            $route->middleware('admin.permission:users.view');
        }
    }
    foreach (['settings', 'features/{feature}'] as $path) {
        Route::patch('/'.$path, [AiManagementController::class, 'mutate'])->middleware(['admin.permission:ai.settings.manage', 'admin.reauth', 'throttle:admin-ai-mutations'])
            ->block(10, 10)->name($path === 'settings' ? 'settings.update' : 'feature.update');
    }
});

foreach (['plans' => 'plan', 'subscriptions' => 'subscription'] as $prefix => $kind) {
    Route::prefix($prefix)->name($prefix.'.')->middleware(['admin.auth', 'admin.permission:'.$prefix.'.view', 'throttle:admin-commerce'])->group(function () use ($kind, $prefix) {
        foreach (['' => 'index', 'statistics' => 'statistics', '{id}' => 'show'] as $path => $operation) {
            Route::get('/'.$path, [CommerceController::class, 'read'])->whereNumber('id')->defaults('kind', $kind)->defaults('operation', $operation)->block(10, 10)->name($operation);
        }
        if ($kind === 'subscription') {
            Route::get('/{id}/history', [CommerceController::class, 'read'])->whereNumber('id')->defaults('kind', $kind)->defaults('operation', 'history')->block(10, 10)->name('history');
        }
        Route::middleware(['admin.permission:'.$prefix.'.manage', 'throttle:admin-commerce-mutations', 'admin.reauth'])->group(function () use ($kind) {
            Route::post('/', [CommerceController::class, 'mutate'])->defaults('kind', $kind)->defaults('operation', 'create')->block(10, 10)->name('create');
            if ($kind === 'plan') {
                Route::patch('/{id}', [CommerceController::class, 'mutate'])->whereNumber('id')->defaults('kind', $kind)->defaults('operation', 'update')->block(10, 10)->name('update');
            }
            foreach ($kind === 'plan' ? ['activate', 'deactivate'] : ['cancel', 'extend'] as $operation) {
                Route::post('/{id}/'.$operation, [CommerceController::class, 'mutate'])->whereNumber('id')->defaults('kind', $kind)->defaults('operation', $operation)->block(10, 10)->name($operation);
            }
        });
    });
}
Route::get('/users/{id}/subscription', [CommerceController::class, 'read'])->whereNumber('id')->defaults('kind', 'subscription')->defaults('operation', 'user')
    ->middleware(['admin.auth', 'admin.permission:users.view', 'admin.permission:subscriptions.view', 'throttle:admin-commerce'])->block(10, 10)->name('users.subscription');

foreach (['books' => 'book', 'marketplace/products' => 'product', 'marketplace/versions' => 'product_version', 'marketplace/purchases' => 'purchase'] as $prefix => $kind) {
    Route::prefix($prefix)->name(str_replace('/', '.', $prefix).'.')->middleware(['admin.auth', 'throttle:admin-marketplace'])->group(function () use ($kind) {
        $controller = MarketplaceController::class;
        $view = match ($kind) {
            'book' => 'books.view', 'purchase' => 'marketplace.purchases.view', default => 'marketplace.products.view'
        };
        $reads = ['/{id}' => 'show'];
        if ($kind !== 'product_version') {
            $reads = ['/' => 'index', '/statistics' => 'statistics'] + $reads;
        }
        if (in_array($kind, ['book', 'product'], true)) {
            $reads['/{id}/history'] = 'history';
            $reads[$kind === 'book' ? '/{id}/chapters' : '/{id}/versions'] = $kind === 'book' ? 'chapters' : 'versions';
        }
        foreach ($reads as $path => $operation) {
            Route::get($path, [$controller, 'read'])->whereNumber('id')->defaults('kind', $kind)->defaults('operation', $operation)
                ->middleware('admin.permission:'.$view)->block(10, 10)->name($operation);
        }
        $operations = match ($kind) {
            'book' => ['restrict', 'restore'], 'product' => ['suspend', 'restore'], 'product_version' => ['review', 'approve', 'reject'], 'purchase' => ['revoke']
        };
        $permission = match ($kind) {
            'book' => 'books.moderate', 'product' => 'marketplace.products.manage', 'product_version' => 'marketplace.products.review', 'purchase' => 'marketplace.purchases.revoke'
        };
        foreach ($operations as $operation) {
            Route::post('/{id}/'.$operation, [$controller, 'mutate'])->whereNumber('id')->defaults('kind', $kind)->defaults('operation', $operation)
                ->middleware(['admin.permission:'.$view, 'admin.permission:'.$permission, 'throttle:admin-marketplace-mutations'])->block(10, 10)->name($operation);
        }
    });
}

foreach (['creator-applications' => 'creator_application', 'creators' => 'creator_profile'] as $prefix => $kind) {
    Route::prefix($prefix)->name($prefix.'.')->middleware(['admin.auth', 'admin.permission:creators.view', 'throttle:admin-creators'])->group(function () use ($kind) {
        $controller = CreatorManagementController::class;
        Route::get('/', [$controller, 'index'])->defaults('kind', $kind)->block(10, 10)->name('index');
        Route::get('/statistics', [$controller, 'statistics'])->defaults('kind', $kind)->block(10, 10)->name('statistics');
        Route::get('/{id}', [$controller, 'show'])->whereNumber('id')->defaults('kind', $kind)->block(10, 10)->name('show');
        Route::get('/{id}/history', [$controller, 'history'])->whereNumber('id')->defaults('kind', $kind)->block(10, 10)->name('history');
        if ($kind === 'creator_profile') {
            Route::get('/{id}/activity-summary', [$controller, 'activity'])->whereNumber('id')->defaults('kind', $kind)->block(10, 10)->name('activity');
        }
        foreach ($kind === 'creator_application' ? ['review', 'approve', 'reject'] : ['suspend', 'restore', 'revoke'] as $operation) {
            $permission = $kind === 'creator_profile' ? 'creators.manage' : ($operation === 'review' ? 'creators.applications.review' : 'creators.applications.resolve');
            Route::post('/{id}/'.$operation, [$controller, 'mutate'])->whereNumber('id')->defaults('kind', $kind)->defaults('operation', $operation)
                ->middleware(['admin.permission:'.$permission, 'throttle:admin-creator-mutations'])->block(10, 10)->name($operation);
        }
    });
}

Route::prefix('appeals')->name('appeals.')->middleware(['admin.auth', 'admin.permission:appeals.view', 'throttle:admin-appeals'])->group(function () {
    Route::get('/', [AccountAppealController::class, 'index'])->block(10, 10)->name('index');
    Route::get('/statistics', [AccountAppealController::class, 'statistics'])->block(10, 10)->name('statistics');
    Route::get('/queue', [AccountAppealController::class, 'index'])->defaults('operation', 'queue')
        ->middleware('admin.permission:appeals.review')->block(10, 10)->name('queue');
    Route::get('/{appeal}', [AccountAppealController::class, 'show'])->whereNumber('appeal')->block(10, 10)->name('show');
    Route::get('/{appeal}/history', [AccountAppealController::class, 'history'])->whereNumber('appeal')->block(10, 10)->name('history');
    foreach (['claim', 'assign', 'release', 'escalate', 'approve', 'reject'] as $operation) {
        Route::post('/{appeal}/'.$operation, [AccountAppealController::class, 'workflow'])->whereNumber('appeal')
            ->defaults('operation', $operation)->middleware(['admin.permission:appeals.review', 'throttle:admin-appeal-mutations'])
            ->block(10, 10)->name($operation);
    }
});

Route::prefix('reports')->name('reports.')->middleware(['admin.auth', MonitorReportAccess::class, 'admin.permission:reports.view', 'throttle:admin-reports'])->group(function () {
    Route::get('/', [ReportManagementController::class, 'index'])->block(10, 10)->name('index');
    Route::get('/statistics', [ReportManagementController::class, 'statistics'])->block(10, 10)->name('statistics');
    Route::get('/queue', [ReportManagementController::class, 'index'])->defaults('operation', 'queue')
        ->middleware('admin.permission:reports.review')->block(10, 10)->name('queue');
    Route::get('/{report}', [ReportManagementController::class, 'show'])->whereNumber('report')->block(10, 10)->name('show');
    Route::get('/{report}/evidence', [ReportManagementController::class, 'evidence'])->whereNumber('report')
        ->middleware(['admin.permission:reports.review', 'throttle:admin-report-evidence'])->block(10, 10)->name('evidence');
    Route::get('/{report}/history', [ReportManagementController::class, 'history'])->whereNumber('report')->block(10, 10)->name('history');
    Route::get('/{report}/actions', [ReportManagementController::class, 'reportActions'])->whereNumber('report')
        ->middleware('admin.permission:moderation.actions.view')->block(10, 10)->name('actions.index');
    Route::post('/{report}/actions', [ReportManagementController::class, 'applyAction'])->whereNumber('report')
        ->middleware(['admin.permission:reports.review', 'throttle:admin-content-mutations'])->block(10, 10)->name('actions.store');
    foreach (['claim', 'assign', 'release', 'priority', 'escalate', 'resolve', 'dismiss', 'reopen'] as $operation) {
        $permission = in_array($operation, ['resolve', 'dismiss'], true) ? 'reports.'.$operation : 'reports.review';
        Route::post('/{report}/'.$operation, [ReportManagementController::class, 'workflow'])->whereNumber('report')
            ->defaults('operation', $operation)->middleware(['admin.permission:'.$permission, 'throttle:admin-report-workflows'])
            ->block(10, 10)->name($operation);
    }
});

Route::prefix('moderation/actions')->name('moderation.actions.')->middleware(['admin.auth', MonitorReportAccess::class, 'admin.permission:moderation.actions.view', 'throttle:admin-reports'])->group(function () {
    Route::get('/', [ReportManagementController::class, 'actions'])->block(10, 10)->name('index');
    Route::get('/statistics', [ReportManagementController::class, 'actionStatistics'])->block(10, 10)->name('statistics');
    Route::get('/{action}', [ReportManagementController::class, 'action'])->whereNumber('action')->block(10, 10)->name('show');
    Route::post('/{action}/reverse', [ReportManagementController::class, 'reverse'])->whereNumber('action')
        ->middleware('throttle:admin-content-mutations')->block(10, 10)->name('reverse');
});

foreach (['posts', 'comments'] as $kind) {
    Route::prefix($kind)->name($kind.'.')->middleware(['admin.auth', 'throttle:admin-tracking'])->group(function () use ($kind) {
        $reads = $kind === 'posts' ? ['comments', 'reactions', 'media', 'moderation-history'] : ['replies', 'moderation-history'];
        foreach ([['GET', '/', 'index'], ['GET', '/statistics', 'statistics'], ['GET', '/{social_id}', 'show'],
            ...array_map(fn ($read) => ['GET', '/{social_id}/'.$read, $read], $reads),
            ['POST', '/{social_id}/restrict', 'restrict'], ['POST', '/{social_id}/restore', 'restore']] as [$method,$path,$operation]) {
            $route = Route::match([$method], $path, [SocialManagementController::class, 'handle'])
                ->defaults('social_kind', $kind)->defaults('social_operation', $operation)
                ->middleware('admin.permission:'.$kind.($method === 'GET' ? '.view_moderation' : '.moderate'))
                ->whereNumber('social_id')->block(10, 10)->name($operation);
            if ($method === 'POST') {
                $route->middleware('throttle:admin-content-mutations');
            }
        }
    });
}

foreach (['trackers', 'entries'] as $kind) {
    Route::prefix($kind)->name($kind.'.')->middleware(['admin.auth', 'throttle:admin-tracking'])->group(function () use ($kind) {
        $reads = $kind === 'trackers' ? ['entries', 'lifecycle-history', 'habit-rules', 'moderation-history'] : ['media', 'moderation-history'];
        foreach ([['GET', '/', 'index'], ['GET', '/statistics', 'statistics'], ['GET', '/{tracking_id}', 'show'],
            ...array_map(fn ($read) => ['GET', '/{tracking_id}/'.$read, $read], $reads),
            ['POST', '/{tracking_id}/restrict', 'restrict'], ['POST', '/{tracking_id}/restore', 'restore']] as [$method, $path, $operation]) {
            $route = Route::match([$method], $path, [TrackingManagementController::class, 'handle'])
                ->defaults('tracking_kind', $kind)->defaults('tracking_operation', $operation)
                ->middleware('admin.permission:'.$kind.($method === 'GET' ? '.view_moderation' : '.moderate'))
                ->whereNumber('tracking_id')->block(10, 10)->name($operation);
            if ($method === 'POST') {
                $route->middleware('throttle:admin-content-mutations');
            }
        }
    });
}

foreach (['categories', 'tags'] as $kind) {
    Route::prefix($kind)->name($kind.'.')->middleware(['admin.auth', 'throttle:admin-taxonomy'])->group(function () use ($kind) {
        foreach ([['GET', '/', 'index'], ['GET', '/statistics', 'statistics'], ['GET', '/{taxonomy_id}', 'show'],
            ['POST', '/', 'create'], ['PATCH', '/{taxonomy_id}', 'update'],
            ['POST', '/{taxonomy_id}/activate', 'activate'], ['POST', '/{taxonomy_id}/deactivate', 'deactivate']] as [$method, $path, $operation]) {
            $mutation = $method !== 'GET';
            $route = Route::match([$method], $path, [TaxonomyController::class, 'handle'])
                ->defaults('taxonomy_kind', $kind)->defaults('taxonomy_operation', $operation)
                ->middleware('admin.permission:'.$kind.($mutation ? '.manage' : '.view'))
                ->whereNumber('taxonomy_id')->block(10, 10)->name($operation);
            if ($mutation) {
                $route->middleware('throttle:admin-taxonomy-mutations');
            }
        }
    });
}

Route::get('/csrf-token', fn (Request $request) => response()->json([
    'success' => true,
    'data' => ['csrf_token' => $request->session()->token()],
]))->block(10, 10)->name('csrf-token');

Route::prefix('auth')->name('auth.')->group(function () {
    Route::prefix('enrollment')->name('enrollment.')->middleware('throttle:admin-enrollment')->group(function () {
        Route::post('/validate', [AdminEnrollmentController::class, 'validateInvitation'])->block(10, 10)->name('validate');
        Route::post('/setup', [AdminEnrollmentController::class, 'setup'])->block(10, 10)->name('setup');
        Route::post('/confirm', [AdminEnrollmentController::class, 'confirm'])->middleware('throttle:admin-enrollment-confirm')
            ->block(10, 10)->name('confirm');
    });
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

Route::prefix('admins')->name('admins.')->middleware(['admin.auth', 'admin.super', 'throttle:admin-management'])->group(function () {
    Route::middleware('admin.permission:admins.view')->group(function () {
        Route::get('/', [AdministratorController::class, 'index'])->block(10, 10)->name('index');
        Route::get('/statistics', [AdministratorController::class, 'statistics'])->block(10, 10)->name('statistics');
        Route::get('/{admin}', [AdministratorController::class, 'show'])->whereNumber('admin')->block(10, 10)->name('show');
        Route::get('/{admin}/activity-history', [AdministratorSessionController::class, 'activity'])
            ->middleware('admin.permission:audit_logs.view,security_events.view')->whereNumber('admin')->block(10, 10)->name('activity');
    });
    Route::post('/', [AdministratorController::class, 'store'])
        ->middleware(['admin.permission:admins.create', 'throttle:admin-management-mutations', 'admin.reauth'])
        ->block(10, 10)->name('store');
    Route::patch('/{admin}', [AdministratorController::class, 'update'])
        ->middleware(['admin.permission:admins.update', 'throttle:admin-management-mutations', 'admin.reauth'])
        ->whereNumber('admin')->block(10, 10)->name('update');
    Route::post('/{admin}/deactivate', [AdministratorController::class, 'deactivate'])
        ->middleware(['admin.permission:admins.deactivate', 'throttle:admin-management-mutations', 'admin.reauth'])
        ->whereNumber('admin')->block(10, 10)->name('deactivate');
    Route::post('/{admin}/reactivate', [AdministratorController::class, 'reactivate'])
        ->middleware(['admin.permission:admins.reactivate', 'throttle:admin-management-mutations', 'admin.reauth'])
        ->whereNumber('admin')->block(10, 10)->name('reactivate');
    Route::post('/{admin}/invitation/resend', [AdministratorController::class, 'resend'])
        ->middleware(['admin.permission:admins.create', 'throttle:admin-management-mutations', 'admin.reauth'])
        ->whereNumber('admin')->block(10, 10)->name('invitation.resend');
    Route::post('/{admin}/security/reset', [AdministratorController::class, 'resetSecurity'])
        ->middleware(['admin.permission:admins.security.reset', 'throttle:admin-management-mutations', 'admin.reauth'])
        ->whereNumber('admin')->block(10, 10)->name('security.reset');
    Route::get('/{admin}/sessions', [AdministratorSessionController::class, 'index'])
        ->middleware('admin.permission:admins.sessions.view')->whereNumber('admin')->block(10, 10)->name('sessions.index');
    Route::delete('/{admin}/sessions/{session_ref}', [AdministratorSessionController::class, 'destroy'])
        ->middleware(['admin.permission:admins.sessions.revoke', 'throttle:admin-management-mutations', 'admin.reauth'])
        ->whereNumber('admin')->where('session_ref', '[a-f0-9]{64}')->block(10, 10)->name('sessions.destroy');
    Route::post('/{admin}/sessions/revoke-all', [AdministratorSessionController::class, 'revokeAll'])
        ->middleware(['admin.permission:admins.sessions.revoke', 'throttle:admin-management-mutations', 'admin.reauth'])
        ->whereNumber('admin')->block(10, 10)->name('sessions.revoke-all');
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

Route::prefix('users')->name('users.')->middleware(['admin.auth', 'throttle:admin-api'])->group(function () {
    Route::middleware('admin.permission:users.view')->group(function () {
        Route::get('/', [UserManagementController::class, 'index'])->block(10, 10)->name('index');
        Route::get('/statistics', [UserManagementController::class, 'statistics'])->block(10, 10)->name('statistics');
        Route::get('/{user}', [UserManagementController::class, 'show'])->whereNumber('user')->block(10, 10)->name('show');
        Route::get('/{user}/activity-summary', [UserManagementController::class, 'activity'])
            ->whereNumber('user')->block(10, 10)->name('activity');
        Route::get('/{user}/moderation-history', [UserManagementController::class, 'history'])
            ->middleware('admin.permission:moderation.actions.view')->whereNumber('user')->block(10, 10)->name('history');
    });

    $permissions = [
        'warn' => 'users.warn', 'suspend' => 'users.suspend', 'restore' => 'users.restore_temporary',
        'ban' => 'users.ban', 'unban' => 'users.restore_permanent',
    ];
    foreach ($permissions as $operation => $permission) {
        $permanent = in_array($operation, ['ban', 'unban'], true);
        $middleware = $permanent ? ['admin.super', 'admin.permission:'.$permission, 'admin.reauth'] : ['admin.permission:'.$permission];
        Route::post('/{user}/'.$operation, [UserManagementController::class, 'moderate'])
            ->middleware(['throttle:admin-user-mutations', ...$middleware])->whereNumber('user')
            ->defaults('operation', $operation)->block(10, 10)->name($operation);
    }
});
