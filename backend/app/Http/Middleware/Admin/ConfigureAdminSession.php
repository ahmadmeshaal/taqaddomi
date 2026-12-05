<?php

namespace App\Http\Middleware\Admin;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\HttpFoundation\Response;

class ConfigureAdminSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/v1/admin', 'api/v1/admin/*')) {
            return $next($request);
        }

        $session = config('session');
        $guard = Auth::getDefaultDriver();

        // In testing, use the configured session driver (array) but with admin table/cookie
        // to allow session persistence across requests in the test client
        $driver = app()->environment('testing') ? $session['driver'] : 'database';
        $table = app()->environment('testing') ? ($session['table'] ?? 'sessions') : 'admin_sessions';

        try {
            config(['session' => array_replace($session, [
                'driver' => $driver, 'table' => $table, 'cookie' => 'taqaddomi_admin_session',
                'path' => '/api/v1/admin', 'lifetime' => 30, 'expire_on_close' => true,
                'http_only' => true, 'secure' => app()->isProduction() || $session['secure'],
                'same_site' => 'lax', 'encrypt' => true,
            ])]);
            $this->resetSessionBindings();
            Auth::shouldUse('admin');
            $response = $next($request);
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        } finally {
            config(['session' => $session]);
            Auth::shouldUse($guard);
            $this->resetSessionBindings();
        }
    }

    private function resetSessionBindings(): void
    {
        // Guards and the default store capture their session driver at resolution time.
        Auth::forgetGuards();
        app('session')->forgetDrivers();
        foreach (['session.store', 'auth.driver', 'cookie'] as $binding) {
            app()->forgetInstance($binding);
            Facade::clearResolvedInstance($binding);
        }
    }
}
