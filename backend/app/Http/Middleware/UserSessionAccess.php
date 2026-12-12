<?php

namespace App\Http\Middleware;

use App\Services\Account\UserSessions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class UserSessionAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $sessions = app(UserSessions::class);
        $guard = Auth::guard('web');
        if ($guard->check()) {
            if ($guard->viaRemember() || ! $sessions->check($request)) {
                $sessions->end($request);
                abort_if($request->attributes->get('user_account_denied') && in_array('auth:web', $request->route()->gatherMiddleware(), true), 403);
            }
        } else {
            $sessions->restore($request);
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
