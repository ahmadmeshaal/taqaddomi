<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VerifyTwoFactorRequest;
use App\Models\Admin\Admin;
use App\Models\Security\SecurityEvent;
use App\Services\Admin\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

class TwoFactorController extends Controller
{
    public function verify(
        VerifyTwoFactorRequest $request,
        TwoFactorService $twoFactorService
    ): JsonResponse
    {
        if (Auth::guard('admin')->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Already authenticated.',
                'code' => 'CONFLICT',
            ], 409);
        }

        // Retrieve pending authentication
        $pending = $request->session()->get('admin_pending');

        if (
            !$pending ||
            now()->timestamp >= $pending['expires_at']
        ) {
            $request->session()->forget('admin_pending');

            return response()->json([
                'success' => false,
                'message' => 'Authentication session expired.',
                'code' => 'AUTHENTICATION_SESSION_EXPIRED',
            ], 401);
        }

        // Find the administrator
        $admin = Admin::find($pending['admin_id']);

        if (!$admin || !$admin->isActive()) {
            $request->session()->forget('admin_pending');

            return response()->json([
                'success' => false,
                'message' => 'Authentication failed.',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        }

        // Rate limiting
        $key = 'admin-2fa:' . $admin->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json([
                'success' => false,
                'message' => 'Too many verification attempts.',
                'code' => 'TOO_MANY_REQUESTS',
                'retry_after' => RateLimiter::availableIn($key),
            ], 429);
        }

        RateLimiter::hit($key, 900);

        // Verify the authentication code
        $verified = $twoFactorService->verify(
            $admin->id,
            $request->validated('code')
        );

        if (!$verified) {

            SecurityEvent::create([
                'admin_id' => $admin->id,
                'event_type' => 'admin_2fa_failed',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'occurred_at' => now(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Invalid authentication code.',
                'code' => 'INVALID_AUTHENTICATION_CODE',
            ], 401);
        }

        // Recheck account status
        $admin->refresh();

        if (!$admin->isActive()) {
            $request->session()->forget('admin_pending');

            return response()->json([
                'success' => false,
                'message' => 'Authentication failed.',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        }

        // Update login timestamp
        $admin->last_login_at = now();
        $admin->save();

        // Record successful authentication
        SecurityEvent::create([
            'admin_id' => $admin->id,
            'event_type' => 'admin_login_success',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'occurred_at' => now(),
        ]);

        RateLimiter::clear($key);

        // Remove temporary authentication state
        $request->session()->forget('admin_pending');

        // Complete authentication without Remember Me
        Auth::guard('admin')->login($admin, false);

        $request->session()->regenerate(true);

        // Store authentication timestamps
        $request->session()->put([
            'admin_authenticated_at' => now()->timestamp,
            'admin_expires_at' => now()->addHours(8)->timestamp,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Login successful.',
            'data' => [
                'authenticated' => true,
                'admin' => [
                    'id' => $admin->id,
                    'full_name' => $admin->full_name,
                    'username' => $admin->username,
                    'email' => $admin->email,
                    'role' => $admin->role,
                ],
                'csrf_token' => $request->session()->token(),
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
