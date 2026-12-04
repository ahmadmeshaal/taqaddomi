<?php

namespace App\Http\Middleware\Admin;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use App\Models\Admin\Admin;

class EnsureAdminAuthenticated
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        /** @var Admin|null $admin */
        $admin = Auth::guard('admin')->user();
        $expiresAt = $request->session()
            ->get('admin_expires_at');

        if (
            !$admin ||
            !$admin->isActive() ||
            !$expiresAt ||
            now()->timestamp >= $expiresAt
        ) {
            Auth::guard('admin')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        }

        return $next($request);
        
    }
}
