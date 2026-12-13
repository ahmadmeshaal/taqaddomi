<?php

namespace App\Http\Middleware;

use App\Models\Account\User;
use App\Services\Account\AccountAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserAccountAccess
{
    public function __construct(private AccountAccess $accounts) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $version = $request->hasSession() ? (int) $request->session()->get('user_auth_version', 1) : null;
        abort_unless($this->accounts->permits($user, $version), 403);

        return $next($request);
    }
}
