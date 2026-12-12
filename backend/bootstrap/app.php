<?php

use App\Http\Middleware\Admin\ConfigureAdminSession;
use App\Http\Middleware\Admin\EnsureAdminAuthenticated;
use App\Http\Middleware\Admin\EnsureAdminPermission;
use App\Http\Middleware\Admin\EnsureRecentReauthentication;
use App\Http\Middleware\Admin\EnsureSuperAdmin;
use App\Http\Middleware\EnsureUserAccountAccess;
use App\Http\Middleware\UserSessionAccess;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

$usesJsonContract = static fn (Request $request): bool => $request->is('/', 'up', 'api/v1', 'api/v1/*');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api/v1',

        then: function () {
            Route::get('/up', function () {
                event(new DiagnosingHealth);

                return response()->json(['success' => true]);
            });

            Route::middleware('web')
                ->prefix('api/v1/admin')
                ->name('admin.')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {

        $middleware->prepend(ConfigureAdminSession::class);
        $middleware->preventRequestsDuringMaintenance(except: ['up']);

        $middleware->statefulApi();
        // API authentication failures must not try to resolve an HTML login route.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/v1/*') ? null : '/login');
        $middleware->prependToPriorityList(AuthenticatesRequests::class, UserSessionAccess::class);

        $middleware->alias([
            'admin.auth' => EnsureAdminAuthenticated::class,
            'admin.permission' => EnsureAdminPermission::class,
            'admin.reauth' => EnsureRecentReauthentication::class,
            'admin.super' => EnsureSuperAdmin::class,
            'user.access' => EnsureUserAccountAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) use ($usesJsonContract): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $usesJsonContract($request) || $request->expectsJson()
        );

        $exceptions->render(function (Throwable $exception, Request $request) use ($usesJsonContract) {
            if (! $usesJsonContract($request) || $exception instanceof HttpResponseException) {
                return null;
            }

            if ($exception instanceof ValidationException) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed.',
                    'code' => 'VALIDATION_ERROR',
                    'errors' => $exception->errors(),
                ], $exception->status)->header('Cache-Control', 'no-store');
            }

            $status = match (true) {
                $exception instanceof AuthenticationException => 401,
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                default => 500,
            };

            [$code, $message] = match ($status) {
                400 => ['BAD_REQUEST', 'Invalid request.'],
                401 => ['UNAUTHENTICATED', 'Unauthenticated.'],
                403 => ['FORBIDDEN', 'You are not authorized to perform this action.'],
                404 => ['NOT_FOUND', 'Resource not found.'],
                405 => ['METHOD_NOT_ALLOWED', 'Method not allowed.'],
                409 => ['CONFLICT', 'Request conflicts with the current state.'],
                419 => ['CSRF_TOKEN_MISMATCH', 'CSRF token mismatch.'],
                429 => ['TOO_MANY_REQUESTS', 'Too many requests.'],
                500 => ['INTERNAL_SERVER_ERROR', 'Internal server error.'],
                503 => ['SERVICE_UNAVAILABLE', 'Service unavailable.'],
                default => ['REQUEST_FAILED', Response::$statusTexts[$status] ?? 'Request failed.'],
            };

            // Keep protocol headers such as Allow and Retry-After.
            $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];

            return response()->json([
                'success' => false,
                'message' => $message,
                'code' => $code,
            ], $status, $headers)->header('Cache-Control', 'no-store');
        });
    })
    ->create();
