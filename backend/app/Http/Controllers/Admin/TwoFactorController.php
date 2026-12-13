<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VerifyTwoFactorRequest;
use App\Models\Admin\Admin;
use App\Services\Admin\AdminAuthorizationService;
use App\Services\Admin\AdminSecurityEvents;
use App\Services\Admin\AdminSessionService;
use App\Services\Admin\AuthenticationEvents;
use App\Services\Admin\AuthenticationThrottle;
use App\Services\Admin\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class TwoFactorController extends Controller
{
    public function verify(
        VerifyTwoFactorRequest $request,
        TwoFactorService $twoFactorService
    ): JsonResponse {
        // Retrieve pending authentication
        $pending = $request->session()->get('admin_pending');

        if (
            ! is_array($pending) || ! isset($pending['admin_id'], $pending['expires_at'], $pending['auth_version']) ||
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

        if (! $admin || ! $admin->isActive() || $admin->recovery_required || ! AdminAuthorizationService::supportsRole($admin->role)) {
            $request->session()->forget('admin_pending');

            return response()->json([
                'success' => false,
                'message' => 'Authentication failed.',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        }

        // Verify auth_version matches (prevents stale pending sessions after credential rotation)
        if ($pending['auth_version'] !== $admin->auth_version) {
            $request->session()->forget('admin_pending');

            return response()->json([
                'success' => false,
                'message' => 'Authentication session invalidated due to security changes.',
                'code' => 'AUTHENTICATION_SESSION_INVALIDATED',
            ], 401);
        }

        // Rate limiting
        $key = 'admin-2fa:'.$admin->id;

        if ($response = AuthenticationThrottle::limit($key)) {
            return $response;
        }

        RateLimiter::hit($key, 900);

        // Verify the authentication code
        $result = $twoFactorService->verifyWithResult(
            $admin->id,
            $request->validated('code'),
            $pending['auth_version'],
        );

        if (! $result['verified']) {

            AuthenticationEvents::record('admin_2fa_failed', $request, $admin);

            return response()->json([
                'success' => false,
                'message' => 'Invalid authentication code.',
                'code' => 'INVALID_AUTHENTICATION_CODE',
            ], 401);
        }

        // Recheck account status
        $admin->refresh();

        if (! $admin->isActive() || $admin->recovery_required || ! $admin->hasTwoFactorEnabled()
            || $admin->auth_version !== $pending['auth_version']) {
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
        AuthenticationEvents::record('admin_login_success', $request, $admin, $result['method']);

        RateLimiter::clear($key);

        // Remove temporary authentication state
        $request->session()->forget('admin_pending');

        // Complete authentication without Remember Me
        Auth::guard('admin')->login($admin, false);

        $request->session()->regenerate(true);

        // Store authentication timestamps and auth_version
        $request->session()->put([
            'admin_authenticated_at' => now()->timestamp,
            'admin_expires_at' => now()->addHours(8)->timestamp,
            'admin_auth_version' => $admin->auth_version,
        ]);

        $responseData = [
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
        ];

        // Add recovery codes low indicator if recovery code was used
        if ($result['method'] === 'recovery_code') {
            $twoFactor = $admin->twoFactor;
            if ($twoFactor && count($twoFactor->recovery_code_hashes) <= 2) {
                $responseData['data']['recovery_codes_low'] = true;
            }
        }

        return response()->json($responseData)->header('Cache-Control', 'no-store');
    }

    /**
     * Get the current admin's two-factor authentication status.
     */
    public function status(Request $request): JsonResponse
    {
        $admin = $request->user('admin');

        if (! $admin) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        }

        $twoFactor = $admin->twoFactor;

        $enabled = $twoFactor && $twoFactor->isConfirmed();
        $recoveryCodesRemaining = $enabled ? count($twoFactor->recovery_code_hashes) : 0;

        return response()->json([
            'success' => true,
            'data' => [
                'enabled' => $enabled,
                'mandatory' => true,
                'confirmed_at' => $enabled ? $twoFactor->confirmed_at?->toIso8601String() : null,
                'recovery_codes_remaining' => $recoveryCodesRemaining,
                'recovery_codes_low' => $recoveryCodesRemaining <= 2 && $recoveryCodesRemaining > 0,
            ],
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Regenerate recovery codes for the current admin.
     */
    public function regenerateRecoveryCodes(
        Request $request,
        TwoFactorService $twoFactorService,
        AdminSessionService $sessions,
    ): JsonResponse {
        $admin = $request->user('admin');

        $key = 'admin-recovery-regeneration:'.$admin->id;

        if ($response = AuthenticationThrottle::limit($key)) {
            return $response;
        }

        RateLimiter::hit($key, 86400); // 24 hours

        $result = DB::transaction(function () use ($twoFactorService, $sessions, $request) {
            $actor = $sessions->lockCurrentActor($request);
            $sessions->consumeReauthentication($request);
            $result = $twoFactorService->regenerateRecoveryCodes($actor->id, $actor->auth_version);
            AdminSecurityEvents::mutation($request, $actor, 'admin_recovery_codes_regenerated',
                'admin.recovery_codes_regenerated', $actor, ['remaining_codes' => count($result['recovery_hashes'])]);

            return $result;
        });
        RateLimiter::clear($key);

        return response()->json([
            'success' => true,
            'message' => 'Recovery codes regenerated successfully.',
            'data' => [
                'recovery_codes' => $result['recovery_codes'],
                'recovery_codes_remaining' => count($result['recovery_codes']),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }
}
