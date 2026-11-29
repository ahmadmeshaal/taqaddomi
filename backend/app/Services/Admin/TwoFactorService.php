<?php

namespace App\Services\Admin;

use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorService
{
    public function verify(int $adminId, string $code): bool
    {
        return DB::transaction(function () use ($adminId, $code) {

            $admin = Admin::whereKey($adminId)
                ->lockForUpdate()
                ->first();

            if (!$admin || !$admin->isActive()) {
                return false;
            }

            $twoFactor = AdminTwoFactor::where('admin_id', $adminId)
                ->lockForUpdate()
                ->first();

            if (!$twoFactor || !$twoFactor->isConfirmed()) {
                return false;
            }

            $code = trim($code);

            // Verify TOTP code
            if (preg_match('/^[0-9]{6}$/', $code)) {
                return $this->verifyTotp($twoFactor, $code);
            }

            // Verify recovery code
            if (preg_match('/^[a-f0-9]{20}$/i', $code)) {
                return $this->verifyRecoveryCode(
                    $twoFactor,
                    strtolower($code)
                );
            }

            return false;
        });
    }

    private function verifyTotp(
        AdminTwoFactor $twoFactor,
        string $code
    ): bool
    {
        $google2fa = new Google2FA();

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
    ): bool
    {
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
}
