<?php

namespace App\Http\Middleware;

use App\Models\Account\User;
use Closure;
use Illuminate\Http\Request;

/** Apply after auth:web and user.access only to publishing/messaging operations. */
class RequireVerifiedUser
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user('web');
        abort_unless($user instanceof User, 401);
        abort_unless($user->email_verified_at !== null, 403, 'Email verification required.');

        return $next($request);
    }
}
