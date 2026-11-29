<?php

namespace App\Http\Middleware\Admin;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ConfigureAdminSession
{
    public function handle(
        
        Request $request,
        Closure $next
    ): Response
    {
        if ($request->is('api/v1/admin', 'api/v1/admin/*')) {
            config([
                'session.driver' => 'database',//store sessions in the database
                'session.table' => 'admin_sessions',//use a separate table for admin sessions
                'session.cookie' => 'taqaddomi_admin_session',//use a separate cookie for admin sessions
                'session.lifetime' => 30,//set session lifetime to 30 minutes
                'session.expire_on_close' => true,//set session to expire when the browser is closed
                'session.path' => '/api/v1/admin',
                'session.http_only' => true,
                'session.same_site' => 'lax',
                'session.encrypt' => true,
            ]);

            Auth::shouldUse('admin');//use the admin guard for authentication
        }

        return $next($request);
    }
}
