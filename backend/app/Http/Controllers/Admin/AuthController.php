<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LoginRequest;
use App\Http\Requests\Admin\ReauthenticateRequest;
use App\Models\Admin\Admin;
use App\Services\Admin\AdminAuthorizationService;
use App\Services\Admin\AdminSessionService;
use App\Services\Admin\AuthenticationEvents;
use App\Services\Admin\AuthenticationThrottle;
use App\Services\Admin\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $session = $request->session();
        $session->forget('admin_pending');
        $email = $request->validated('email');
        $key = 'admin-login:'.hash('sha256', $email);
        if ($response = AuthenticationThrottle::limit($key)) {
            return $response;
        }

        $admin = Admin::where('email', $email)->first();
        $password = $request->validated('password');
        // Perform a configured password hash even when the email is unknown.
        if (! $admin) {
            Hash::make($password);
        }
        if (! $admin || ! Hash::check($password, $admin->password) || ! $admin->isActive() || $admin->recovery_required
            || ! AdminAuthorizationService::supportsRole($admin->role)) {
            RateLimiter::hit($key, 900);
            AuthenticationEvents::record('admin_login_failed', $request, $admin);

            return response()->json(['success' => false, 'message' => 'Invalid credentials.', 'code' => 'INVALID_CREDENTIALS'], 401);
        }

        // Check if 2FA is enabled
        if (! $admin->hasTwoFactorEnabled()) {
            RateLimiter::hit($key, 900);
            AuthenticationEvents::record('admin_login_failed', $request, $admin);

            return response()->json([
                'success' => false,
                'message' => 'Two-factor authentication is not configured for this account.',
                'code' => 'TOTP_NOT_CONFIGURED',
            ], 403);
        }

        RateLimiter::clear($key);
        AuthenticationEvents::record('admin_password_verified', $request, $admin);
        $session->regenerate(true);
        $session->put('admin_pending', [
            'admin_id' => $admin->id,
            'expires_at' => now()->addMinutes(5)->timestamp,
            'auth_version' => $admin->auth_version,
        ]);

        return response()->json(['success' => true, 'message' => 'Two-factor authentication required.', 'data' => [
            'authenticated' => false,
            'two_factor_required' => true,
            'two_factor_setup_required' => false,
            'csrf_token' => $session->token(),
        ]]);
    }

    public function permissions(Request $request, AdminAuthorizationService $authorization): JsonResponse
    {
        $request->validate(['admin_id' => 'prohibited', 'role' => 'prohibited']);
        $admin = $request->user('admin');

        return response()->json(['success' => true, 'data' => [
            'role' => $admin->role, 'permissions' => $authorization->permissionsFor($admin),
        ]]);
    }

    public function me(Request $request, AdminSessionService $sessions): JsonResponse
    {
        $admin = $request->user('admin');

        return response()->json(['success' => true, 'data' => [
            'authenticated' => true,
            'admin' => $admin->only(['id', 'full_name', 'username', 'email', 'role', 'is_active', 'last_login_at']),
            'session' => [
                'authenticated_at' => $request->session()->get('admin_authenticated_at'),
                'expires_at' => $request->session()->get('admin_expires_at'),
                'reauthenticated_at' => $sessions->reauthenticatedAt($request),
            ],
        ]]);
    }

    public function logout(Request $request): JsonResponse
    {
        $admin = $request->user('admin');
        Auth::guard('admin')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        try {
            AuthenticationEvents::record('admin_logout', $request, $admin);
        } catch (\Throwable) {
            Log::warning('Administrative logout completed but the security event could not be persisted.');
        }

        return response()->json(['success' => true, 'message' => 'Logged out successfully.', 'data' => ['authenticated' => false]]);
    }

    public function reauthenticate(ReauthenticateRequest $request, TwoFactorService $twoFactorService, AdminSessionService $sessions): JsonResponse
    {
        $admin = $request->user('admin');
        $session = $request->session();
        $sessions->clearReauthentication($request);
        $key = 'admin-reauth:'.$admin->id;
        if ($response = AuthenticationThrottle::limit($key)) {
            return $response;
        }

        $authVersion = $admin->auth_version;
        RateLimiter::hit($key, 900);
        $result = Hash::check($request->validated('password'), $admin->password)
            ? $twoFactorService->verifyWithResult($admin->id, $request->validated('code'), $authVersion)
            : ['verified' => false];
        if (! $result['verified'] || ! $admin->refresh()->isActive() || $admin->recovery_required || ! $admin->hasTwoFactorEnabled()
            || $admin->auth_version !== $authVersion) {
            AuthenticationEvents::record('admin_reauth_failed', $request, $admin);

            return response()->json(['success' => false, 'message' => 'Reauthentication failed.', 'code' => 'REAUTHENTICATION_FAILED'], 401);
        }

        $now = now()->microsecond(0);
        $seconds = min(AdminSessionService::REAUTH_SECONDS, $session->get('admin_expires_at') - $now->timestamp);
        if ($seconds <= 0 || ! $sessions->recordReauthentication($request, $now->timestamp)) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.', 'code' => 'UNAUTHENTICATED'], 401);
        }

        RateLimiter::clear($key);
        AuthenticationEvents::record('admin_reauth_success', $request, $admin, $result['method']);

        return response()->json(['success' => true, 'message' => 'Identity confirmed successfully.', 'data' => [
            'reauthenticated' => true,
            'valid_for_seconds' => $seconds,
            'expires_at' => $now->copy()->addSeconds($seconds)->utc()->toIso8601String(),
        ]]);
    }
}
