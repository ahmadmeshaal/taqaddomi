<?php

namespace App\Console\Commands;

use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use App\Models\Security\SecurityEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use PragmaRX\Google2FA\Google2FA;

class ResetAdminTwoFactor extends Command
{
    protected $signature = 'admin:reset-2fa {email?}';

    protected $description = 'Emergency 2FA reset for an administrator (requires trusted operator)';

    public function handle(): int
    {
        $this->warn('=== EMERGENCY 2FA RESET ===');
        $this->warn('This command should only be used by a trusted server operator.');
        $this->warn('Ensure you have independently verified the administrator\'s identity.');

        // Get the target administrator's email
        $email = $this->argument('email');

        if (!$email) {
            $email = strtolower(trim((string) $this->ask('Administrator email address')));
        }

        // Find the administrator
        $admin = Admin::where('email', $email)->first();

        if (!$admin) {
            $this->error('Administrator not found.');

            return self::FAILURE;
        }

        if (!$admin->isActive()) {
            $this->error('Administrator account is inactive.');

            return self::FAILURE;
        }

        // Prevent Super Admin deletion/reset via this command
        if ($admin->isSuperAdmin()) {
            $this->error('Super Admin 2FA reset requires a separate verified procedure.');

            return self::FAILURE;
        }

        // Require explicit confirmation
        $this->warn("About to RESET 2FA for: {$admin->full_name} ({$admin->email})");
        $this->warn('This will invalidate ALL existing sessions and recovery codes.');

        $reason = trim((string) $this->ask('Reason for reset (required)'));

        if (empty($reason)) {
            $this->error('Recovery reason is required.');

            return self::FAILURE;
        }

        if (! $this->confirm('Are you absolutely sure you want to proceed?')) {
            $this->info('Reset cancelled.');

            return self::SUCCESS;
        }

        // Require the intended administrator to enter their new password securely
        $password = $this->secret('Enter new password for the administrator', false);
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

        // Generate the authenticator secret
        $google2fa = new Google2FA();

        $secret = $google2fa->generateSecretKey(32);

        $this->info('Provide the following to the administrator for Google Authenticator setup:');
        $this->line('Issuer: Taqaddomi Admin');
        $this->line('Account: ' . $admin->email);
        $this->line('Key type: Time based');
        $this->line('Setup key: ' . $secret);

        // Verify the first authenticator code
        $code = trim((string) $this->secret(
            'Enter the 6-digit authenticator code (from administrator)',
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
            $recoveryHashes,
            $reason
        ) {
            $lockedAdmin = Admin::whereKey($admin->id)
                ->lockForUpdate()
                ->first();

            if (
                !$lockedAdmin ||
                !$lockedAdmin->isActive() ||
                $lockedAdmin->isSuperAdmin()
            ) {
                return false;
            }

            // Increment auth_version to invalidate ALL existing sessions
            $lockedAdmin->auth_version = $lockedAdmin->auth_version + 1;
            $lockedAdmin->password = $password;
            $lockedAdmin->save();

            $twoFactor = AdminTwoFactor::where('admin_id', $lockedAdmin->id)
                ->lockForUpdate()
                ->first();

            if (!$twoFactor) {
                $twoFactor = new AdminTwoFactor();
                $twoFactor->admin_id = $lockedAdmin->id;
            }

            $twoFactor->encrypted_secret = $secret;
            $twoFactor->recovery_code_hashes = $recoveryHashes;
            $twoFactor->confirmed_at = now();
            $twoFactor->last_used_time_step = $timeStep;

            $twoFactor->save();

            // Targeted session invalidation: only this admin's sessions
            DB::table('admin_sessions')
                ->where('user_id', $lockedAdmin->id)
                ->delete();

            return true;
        });

        if (!$saved) {
            $this->error('Unable to complete 2FA reset.');

            return self::FAILURE;
        }

        // Record security event
        SecurityEvent::create([
            'admin_id' => $admin->id,
            'event_type' => 'admin_2fa_reset',
            'ip_address' => request()->ip() ?? 'cli',
            'metadata' => [
                'method' => 'trusted_cli_recovery',
                'reason' => $reason,
                'previous_sessions_invalidated' => true,
            ],
            'occurred_at' => now(),
        ]);

        // Record audit log
        \App\Models\Admin\AuditLog::create([
            'actor_id' => null, // CLI/system action, no authenticated admin actor
            'action' => 'admin.2fa_reset',
            'target_type' => 'admin',
            'target_id' => $admin->id,
            'reason' => 'Emergency 2FA reset: ' . $reason,
            'request_id' => null,
            'occurred_at' => now(),
        ]);

        $this->info('Password changed successfully.');
        $this->info('Two-factor authentication has been reset.');

        $this->warn('Save these recovery codes securely and provide them to the administrator.');

        foreach ($recoveryCodes as $index => $recoveryCode) {
            $this->line(($index + 1) . '. ' . $recoveryCode);
        }

        $this->warn('These codes will not be displayed again.');

        return self::SUCCESS;
    }
}
