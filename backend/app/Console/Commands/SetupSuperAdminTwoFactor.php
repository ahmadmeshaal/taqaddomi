<?php

namespace App\Console\Commands;

use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use App\Services\Admin\AdminAccountSecurity;
use App\Models\Security\SecurityEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use PragmaRX\Google2FA\Google2FA;

class SetupSuperAdminTwoFactor extends Command
{
    protected $signature = 'admin:setup-super-2fa';

    protected $description = 'Secure and enroll the Super Admin in 2FA';

    public function handle(): int
    {
        // Find the Super Admin
        $admin = Admin::where('role', 'super_admin')->first();

        if (!$admin || !$admin->isActive()) {
            $this->error('Active Super Admin not found.');

            return self::FAILURE;
        }

        if ($admin->hasTwoFactorEnabled()) {
            $this->error('Two-factor authentication is already enabled.');

            return self::FAILURE;
        }

        // Change the password
        $password = $this->secret('Enter a new password', false);
        $confirmation = $this->secret('Confirm new password', false);

        $validator = Validator::make([
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'password' => [
                'required',
                'confirmed',
                'max:72',
                Password::min(12)
                    ->mixedCase()
                    ->numbers()
                    ->symbols(),
            ],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if (strlen($password) > 72) {
            $this->error('Password exceeds 72 bytes.');

            return self::FAILURE;
        }

        if (Hash::check($password, $admin->password)) {
            $this->error('Choose a different password.');

            return self::FAILURE;
        }

        // Generate the authenticator secret
        $google2fa = new Google2FA();

        $secret = $google2fa->generateSecretKey(32);

        $this->info('Add a new account in Google Authenticator.');
        $this->line('Issuer: Taqaddomi Admin');
        $this->line('Account: ' . $admin->email);
        $this->line('Key type: Time based');
        $this->line('Setup key: ' . $secret);

        // Verify the first authenticator code
        $code = trim((string) $this->secret(
            'Enter the 6-digit authenticator code',
            false
        ));

        if (!preg_match('/^[0-9]{6}$/', $code)) {
            $this->error('Invalid code format.');

            return self::FAILURE;
        }

        $timeStep = $google2fa->verifyKeyNewer(
            $secret,
            $code,
            null,
            1
        );

        if ($timeStep === false) {
            $this->error('Invalid authentication code.');

            return self::FAILURE;
        }

        // Generate 10 recovery codes
        $recoveryCodes = [];
        $recoveryHashes = [];

        for ($i = 0; $i < 10; $i++) {
            $recoveryCode = bin2hex(random_bytes(10));

            $recoveryCodes[] = $recoveryCode;
            $recoveryHashes[] = Hash::make($recoveryCode);
        }

        // Save everything in one transaction
        $saved = DB::transaction(function () use (
            $admin,
            $password,
            $secret,
            $timeStep,
            $recoveryHashes
        ) {
            $lockedAdmin = Admin::whereKey($admin->id)
                ->lockForUpdate()
                ->first();

            if (
                !$lockedAdmin ||
                !$lockedAdmin->isActive() ||
                !$lockedAdmin->isSuperAdmin() ||
                $lockedAdmin->twoFactor()->whereNotNull('confirmed_at')->exists()
            ) {
                return false;
            }

            // Handle any unconfirmed/partial 2FA record
            $existingTwoFactor = $lockedAdmin->twoFactor()->first();
            if ($existingTwoFactor && !$existingTwoFactor->isConfirmed()) {
                $existingTwoFactor->delete();
            }

            $lockedAdmin->password = $password;
            app(AdminAccountSecurity::class)->invalidateLocked($lockedAdmin);

            $twoFactor = new AdminTwoFactor();

            $twoFactor->admin_id = $lockedAdmin->id;
            $twoFactor->encrypted_secret = $secret;
            $twoFactor->recovery_code_hashes = $recoveryHashes;
            $twoFactor->confirmed_at = now();
            $twoFactor->last_used_time_step = $timeStep;

            $twoFactor->save();

            return true;
        });

        if (!$saved) {
            $this->error('Unable to complete enrollment.');

            return self::FAILURE;
        }

        // Record security event
        SecurityEvent::create([
            'admin_id' => $admin->id,
            'event_type' => 'admin_2fa_enabled',
            'ip_address' => request()->ip() ?? 'cli',
            'metadata' => ['method' => 'cli_enrollment'],
            'occurred_at' => now(),
        ]);

        $this->info('Password changed successfully.');
        $this->info('Two-factor authentication enabled.');

        $this->warn('Save these recovery codes securely.');

        foreach ($recoveryCodes as $index => $recoveryCode) {
            $this->line(($index + 1) . '. ' . $recoveryCode);
        }

        $this->warn('These codes will not be displayed again.');

        return self::SUCCESS;
    }
}
