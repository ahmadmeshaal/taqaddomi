<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LoginRequest;
use App\Models\Admin\Admin;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        // Check if the admin is already authenticated
        if (Auth::guard('admin')->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Already authenticated.',
                'code' => 'CONFLICT',
            ], 409);
        }

        $data = $request->validated();

        $request->session()->forget('admin_pending');

        // Generate a unique key for rate limiting based on the email
        $key = 'admin-login:' . hash('sha256', $data['email']);

        // Limit failed login attempts
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json([
                'success' => false,
                'message' => 'Too many login attempts.',
                'code' => 'TOO_MANY_REQUESTS',
                'retry_after' => RateLimiter::availableIn($key),
            ], 429);
        }

        // Find the administrator
        $admin = Admin::where('email', $data['email'])->first();

        // Verify credentials and account status
        if (
            !$admin ||
            !Hash::check($data['password'], $admin->password) ||
            !$admin->isActive()
        ) {
            RateLimiter::hit($key, 900);

            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials.',
                'code' => 'INVALID_CREDENTIALS',
            ], 401);
        }

        RateLimiter::clear($key);

        // Protect against session fixation
        $request->session()->regenerate(true);

        // Store temporary authentication state
        $request->session()->put('admin_pending', [
            'admin_id' => $admin->id,
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Two-factor authentication required.',
            'data' => [
                'authenticated' => false,
                'two_factor_required' => true,
                'two_factor_setup_required' =>
                    !$admin->hasTwoFactorEnabled(),
                'csrf_token' => $request->session()->token(),
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
