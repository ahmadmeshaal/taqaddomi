<?php

namespace App\Http\Middleware\Admin;

use App\Services\Admin\AdminSessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRecentReauthentication
{
    public function __construct(private AdminSessionService $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->attributes->get('admin.authenticated'), 401);
        if (! $this->sessions->hasRecentReauthentication($request)) {
            $this->sessions->rejectReauthentication($request);
        }

        return $next($request);
    }
}
