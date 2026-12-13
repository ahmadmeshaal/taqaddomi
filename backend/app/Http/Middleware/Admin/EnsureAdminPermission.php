<?php

namespace App\Http\Middleware\Admin;

use App\Models\Admin\Admin;
use App\Services\Admin\AdminSecurityEvents;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $actor = $request->user('admin');
        abort_unless($request->attributes->get('admin.authenticated') && $actor instanceof Admin, 401);

        if ($permissions === [] || ! Gate::forUser($actor)->allows($permissions)) {
            AdminSecurityEvents::denied('admin_permission_denied', $request, [
                'permissions' => array_values(array_intersect($permissions, array_keys(config('admin_permissions')))),
                'role' => $actor->role,
            ]);
            abort(403);
        }

        return $next($request);
    }
}
