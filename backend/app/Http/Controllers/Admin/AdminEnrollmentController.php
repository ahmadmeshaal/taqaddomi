<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Admin;
use App\Models\Admin\AdminInvitation;
use App\Models\Admin\AdminTwoFactor;
use App\Models\Admin\AuditLog;
use App\Models\Security\SecurityEvent;
use App\Services\Admin\AdminAccountSecurity;
use App\Services\Admin\AdminInvitationService;
use App\Services\Admin\TwoFactorService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AdminEnrollmentController extends Controller
{
    public function validateInvitation(Request $request, AdminInvitationService $invitations): JsonResponse
    {
        $request->validate(['token' => ['required', 'string', 'max:256']]);
        $invitation = $invitations->eligibleFromToken($request->input('token'));
        if (! $invitation) {
            return $this->invalid();
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('admin_enrollment', [
            'invitation_id' => $invitation->id,
            'admin_id' => $invitation->admin_id,
            'auth_version' => $invitation->auth_version,
            'purpose' => $invitation->purpose,
            'expires_at' => min(now()->addMinutes(config('admin_enrollment.session_minutes'))->timestamp, $invitation->expires_at->timestamp),
        ]);

        return response()->json(['success' => true, 'data' => [
            'enrollment_required' => true,
            'purpose' => $invitation->purpose,
            'expires_at' => $request->session()->get('admin_enrollment.expires_at'),
            'csrf_token' => $request->session()->token(),
        ]])->header('Referrer-Policy', 'no-referrer');
    }

    public function setup(Request $request, TwoFactorService $twoFactor): JsonResponse
    {
        [$context, $invitation] = $this->context($request);
        $request->validate([
            'password' => ['required', 'string', 'confirmed', 'max:72', Password::min(12)->mixedCase()->numbers()->symbols()],
            'password_confirmation' => ['required', 'string'],
        ]);
        if (strlen($request->input('password')) > 72) {
            throw ValidationException::withMessages(['password' => 'Password exceeds 72 bytes.']);
        }
        $secret = $twoFactor->generateSecret();
        $request->session()->put('admin_enrollment_pending', Crypt::encryptString(json_encode([
            'invitation_id' => $context['invitation_id'],
            'password_hash' => Hash::make($request->input('password')),
            'secret' => $secret,
        ], JSON_THROW_ON_ERROR)));
        $email = $invitation->recipient_email;
        $uri = 'otpauth://totp/'.rawurlencode('Taqaddomi Admin:'.$email).'?secret='.$secret.'&issuer='.rawurlencode('Taqaddomi Admin');

        return response()->json(['success' => true, 'data' => [
            'issuer' => 'Taqaddomi Admin', 'account' => $email,
            'setup_key' => $secret, 'otp_auth_uri' => $uri,
            'confirmation_required' => true, 'expires_at' => $context['expires_at'],
        ]])->header('Referrer-Policy', 'no-referrer');
    }

    public function confirm(Request $request, TwoFactorService $twoFactor, AdminAccountSecurity $security): JsonResponse
    {
        [$context] = $this->context($request);
        $request->validate(['code' => ['required', 'regex:/^[0-9]{6}$/D']]);
        $encrypted = $request->session()->get('admin_enrollment_pending');
        if (! is_string($encrypted)) {
            return $this->invalid();
        }
        $pending = json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);
        if (($pending['invitation_id'] ?? null) !== $context['invitation_id']) {
            return $this->invalid();
        }

        $result = DB::transaction(function () use ($request, $context, $pending, $twoFactor, $security) {
            $admin = Admin::query()->lockForUpdate()->find($context['admin_id']);
            $invitation = AdminInvitation::query()->lockForUpdate()->find($context['invitation_id']);
            if (! $admin || ! $invitation || ! $invitation->isUsableFor($admin)
                || $context['auth_version'] !== $admin->auth_version || $context['purpose'] !== $invitation->purpose) {
                return null;
            }
            $timeStep = $twoFactor->verifyTotpForEnrollment($pending['secret'], $request->input('code'));
            if ($timeStep === false) {
                return null;
            }
            $codes = $twoFactor->generateEnrollmentData();
            $admin->password = $pending['password_hash'];
            $admin->recovery_required = false;
            $security->invalidateLocked($admin);
            $twoFactorRow = AdminTwoFactor::query()->where('admin_id', $admin->id)->lockForUpdate()->first() ?? new AdminTwoFactor;
            $twoFactorRow->admin_id = $admin->id;
            $twoFactorRow->encrypted_secret = $pending['secret'];
            $twoFactorRow->recovery_code_hashes = $codes['recovery_hashes'];
            $twoFactorRow->confirmed_at = now();
            $twoFactorRow->last_used_time_step = $timeStep;
            $twoFactorRow->save();
            $invitation->revoked_at = null;
            $invitation->consumed_at = now();
            $invitation->save();
            AuditLog::forceCreate([
                'actor_id' => null, 'action' => 'admin.enrollment_completed',
                'target_type' => 'admin', 'target_id' => $admin->id,
                'after_data' => ['purpose' => $invitation->purpose], 'occurred_at' => now(),
            ]);
            SecurityEvent::create([
                'admin_id' => $admin->id, 'event_type' => 'admin_enrollment_completed',
                'metadata' => ['purpose' => $invitation->purpose], 'occurred_at' => now(),
            ]);

            return $codes['recovery_codes'];
        });
        if ($result === null) {
            return $this->invalid();
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['success' => true, 'message' => 'Administrator enrollment completed successfully.', 'data' => [
            'enrollment_completed' => true, 'authenticated' => false,
            'recovery_codes' => $result, 'login_required' => true,
        ]])->header('Referrer-Policy', 'no-referrer');
    }

    private function context(Request $request): array
    {
        $context = $request->session()->get('admin_enrollment');
        if (! is_array($context) || now()->timestamp >= ($context['expires_at'] ?? 0)) {
            return $this->invalid();
        }
        $invitation = AdminInvitation::query()->with(['admin.twoFactor'])->find($context['invitation_id'] ?? 0);
        if (! $invitation || ! $invitation->isUsableFor($invitation->admin)
            || $context['admin_id'] !== $invitation->admin_id || $context['auth_version'] !== $invitation->auth_version) {
            return $this->invalid();
        }

        return [$context, $invitation];
    }

    private function invalid(): never
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'The enrollment invitation is invalid or no longer available.',
            'code' => 'INVALID_ENROLLMENT_INVITATION',
        ], 401));
    }
}
