<?php

namespace App\Services\Admin;

use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorService
{
    public function __construct(private AdminAccountSecurity $accountSecurity) {}

    public function verify(int $adminId, string $code): bool
    {
        $result = $this->verifyWithResult($adminId, $code);

        return $result['verified'];
    }

    /**
     * Verify TOTP or recovery code and return detailed result.
     *
     * @return array{verified: bool, method: 'totp'|'recovery_code'|'failed'}
     */
    public function verifyWithResult(int $adminId, string $code, ?int $authVersion = null): array
    {
        return DB::transaction(function () use ($adminId, $code, $authVersion) {

            $admin = Admin::whereKey($adminId)
                ->lockForUpdate()
                ->first();

            if (! $admin || ! $admin->isActive() || $admin->recovery_required || ($authVersion !== null && $admin->auth_version !== $authVersion)) {
                return ['verified' => false, 'method' => 'failed'];
            }

            $twoFactor = AdminTwoFactor::where('admin_id', $adminId)
                ->lockForUpdate()
                ->first();

            if (! $twoFactor || ! $twoFactor->isConfirmed()) {
                return ['verified' => false, 'method' => 'failed'];
            }

            $code = trim($code);

            // Verify TOTP code
            if (preg_match('/^[0-9]{6}$/', $code)) {
                $verified = $this->verifyTotp($twoFactor, $code);

                return ['verified' => $verified, 'method' => $verified ? 'totp' : 'failed'];
            }

            // Verify recovery code
            if (preg_match('/^[a-f0-9]{20}$/i', $code)) {
                $verified = $this->verifyRecoveryCode(
                    $twoFactor,
                    strtolower($code)
                );

                return ['verified' => $verified, 'method' => $verified ? 'recovery_code' : 'failed'];
            }

            return ['verified' => false, 'method' => 'failed'];
        });
    }

    private function verifyTotp(
        AdminTwoFactor $twoFactor,
        string $code
    ): bool {
        $google2fa = new Google2FA;

        $timeStep = $google2fa->verifyKeyNewer(
            $twoFactor->encrypted_secret,
            $code,
            $twoFactor->last_used_time_step,
            1
        );

        if ($timeStep === false) {
            return false;
        }

        $twoFactor->last_used_time_step = $timeStep;

        $twoFactor->save();

        return true;
    }

    private function verifyRecoveryCode(
        AdminTwoFactor $twoFactor,
        string $code
    ): bool {
        $hashes = $twoFactor->recovery_code_hashes;

        foreach ($hashes as $index => $hash) {

            if (Hash::check($code, $hash)) {

                unset($hashes[$index]);

                $twoFactor->recovery_code_hashes =
                    array_values($hashes);

                $twoFactor->save();

                return true;
            }
        }

        return false;
    }

    /**
     * Generate a new TOTP secret and recovery codes for enrollment.
     *
     * @return array{secret: string, recovery_codes: string[], recovery_hashes: string[]}
     */
    public function generateEnrollmentData(): array
    {
        $secret = $this->generateSecret();

        $recoveryCodes = [];
        $recoveryHashes = [];

        for ($i = 0; $i < 10; $i++) {
            $recoveryCode = bin2hex(random_bytes(10));

            $recoveryCodes[] = $recoveryCode;
            $recoveryHashes[] = Hash::make($recoveryCode);
        }

        return [
            'secret' => $secret,
            'recovery_codes' => $recoveryCodes,
            'recovery_hashes' => $recoveryHashes,
        ];
    }

    public function generateSecret(): string
    {
        return (new Google2FA)->generateSecretKey(32);
    }

    /**
     * Verify a TOTP code against a secret without saving (for enrollment confirmation).
     */
    public function verifyTotpForEnrollment(string $secret, string $code): int|false
    {
        $google2fa = new Google2FA;

        return $google2fa->verifyKeyNewer($secret, $code, 0, 1);
    }

    /**
     * Save confirmed enrollment data.
     */
    public function saveEnrollment(
        Admin $admin,
        string $secret,
        int $timeStep,
        array $recoveryHashes
    ): AdminTwoFactor {
        return DB::transaction(function () use ($admin, $secret, $timeStep, $recoveryHashes) {
            $lockedAdmin = Admin::whereKey($admin->id)
                ->lockForUpdate()
                ->first();

            if (
                ! $lockedAdmin ||
                ! $lockedAdmin->isActive() ||
                $lockedAdmin->twoFactor()->exists()
            ) {
                throw new \RuntimeException('Unable to complete enrollment.');
            }

            // Increment auth_version to invalidate existing sessions
            $this->accountSecurity->invalidateLocked($lockedAdmin);

            $twoFactor = new AdminTwoFactor;

            $twoFactor->admin_id = $lockedAdmin->id;
            $twoFactor->encrypted_secret = $secret;
            $twoFactor->recovery_code_hashes = $recoveryHashes;
            $twoFactor->confirmed_at = now();
            $twoFactor->last_used_time_step = $timeStep;

            $twoFactor->save();

            return $twoFactor;
        });
    }

    /**
     * Regenerate recovery codes for an authenticated admin.
     *
     * @return array{recovery_codes: string[], recovery_hashes: string[]}
     */
    public function regenerateRecoveryCodes(int $adminId, ?int $authVersion = null): array
    {
        return DB::transaction(function () use ($adminId, $authVersion) {
            $admin = Admin::whereKey($adminId)
                ->lockForUpdate()
                ->first();

            if (! $admin || ! $admin->isActive() || ($authVersion !== null && $admin->auth_version !== $authVersion)) {
                throw new \RuntimeException('Administrator not found or inactive.');
            }

            $twoFactor = AdminTwoFactor::where('admin_id', $adminId)
                ->lockForUpdate()
                ->first();

            if (! $twoFactor || ! $twoFactor->isConfirmed()) {
                throw new \RuntimeException('Two-factor authentication not confirmed.');
            }

            $recoveryCodes = [];
            $recoveryHashes = [];

            for ($i = 0; $i < 10; $i++) {
                $recoveryCode = bin2hex(random_bytes(10));

                $recoveryCodes[] = $recoveryCode;
                $recoveryHashes[] = Hash::make($recoveryCode);
            }

            $twoFactor->recovery_code_hashes = $recoveryHashes;
            $twoFactor->save();

            // Increment auth_version to invalidate existing sessions
            $this->accountSecurity->invalidateLocked($admin);

            return [
                'recovery_codes' => $recoveryCodes,
                'recovery_hashes' => $recoveryHashes,
            ];
        });
    }

    /**
     * Reset 2FA entirely (for emergency recovery).
     */
    public function resetTwoFactor(
        int $adminId,
        string $newPassword,
        string $secret,
        int $timeStep,
        array $recoveryHashes
    ): AdminTwoFactor {
        return DB::transaction(function () use ($adminId, $newPassword, $secret, $timeStep, $recoveryHashes) {
            $admin = Admin::whereKey($adminId)
                ->lockForUpdate()
                ->first();

            if (! $admin || ! $admin->isActive()) {
                throw new \RuntimeException('Administrator not found or inactive.');
            }

            // Increment auth_version to invalidate all existing sessions
            $admin->password = $newPassword;
            $this->accountSecurity->invalidateLocked($admin);

            $twoFactor = AdminTwoFactor::where('admin_id', $adminId)
                ->lockForUpdate()
                ->first();

            if (! $twoFactor) {
                $twoFactor = new AdminTwoFactor;
                $twoFactor->admin_id = $adminId;
            }

            $twoFactor->encrypted_secret = $secret;
            $twoFactor->recovery_code_hashes = $recoveryHashes;
            $twoFactor->confirmed_at = now();
            $twoFactor->last_used_time_step = $timeStep;

            $twoFactor->save();

            return $twoFactor;
        });
    }
}
