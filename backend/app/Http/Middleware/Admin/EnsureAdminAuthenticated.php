<?php

namespace App\Http\Middleware\Admin;

use App\Services\Admin\AdminAuthorizationService;
use App\Services\Admin\AdminSecurityEvents;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminAuthenticated
{
    public function handle(Request $request, Closure $next, string $mode = 'authenticated'): Response
    {
        $admin = $request->user('admin');
        $session = $request->session();
        $start = $session->get('admin_authenticated_at');
        $end = $session->get('admin_expires_at');
        $sessionAuthVersion = $session->get('admin_auth_version');
        $now = now()->timestamp;
        $valid = $admin && $admin->isActive() && ! $admin->recovery_required && AdminAuthorizationService::supportsRole($admin->role)
            && is_int($start) && is_int($end)
            && $start <= $now && $now < $end && $end <= $start + 8 * 3600
            && $admin->hasTwoFactorEnabled()
            && $sessionAuthVersion === $admin->auth_version;

        if ($admin && ! $valid) {
            AdminSecurityEvents::denied(is_int($end) && $end <= $now
                ? 'admin_session_expired' : 'admin_session_invalidated', $request);
            Auth::guard('admin')->logoutCurrentDevice();
            $session->invalidate();
            $session->regenerateToken();
        }

        if ($mode === 'guest') {
            return $valid ? response()->json(['success' => false, 'message' => 'Already authenticated.', 'code' => 'CONFLICT'], 409)
                : $next($request);
        }

        if (! $valid) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.', 'code' => 'UNAUTHENTICATED'], 401);
        }

        $request->attributes->set('admin.authenticated', true);

        return $next($request);
    }
}
