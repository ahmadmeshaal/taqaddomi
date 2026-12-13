<?php

namespace App\Http\Middleware\Admin;

use App\Models\Admin\Admin;
use App\Services\Admin\AdminSecurityEvents;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user('admin');
        abort_unless($request->attributes->get('admin.authenticated') && $actor instanceof Admin, 401);

        if (! $actor->isSuperAdmin()) {
            AdminSecurityEvents::denied('admin_super_access_denied', $request);
            abort(403);
        }

        return $next($request);
    }
}
