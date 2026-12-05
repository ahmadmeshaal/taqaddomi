<?php

namespace App\Console\Commands;

use App\Models\Admin\Admin;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateSuperAdmin extends Command
{
    protected $signature = 'admin:create-super';

    protected $description = 'Create the platform super admin account';

    public function handle(): int
    {
        // Check if a Super Admin already exists
        if (Admin::where('role', 'super_admin')->exists()) {
            $this->error('A Super Admin already exists.');

            return self::FAILURE;
        }

        // Collect account information
        $fullName = trim((string) $this->ask('Full name'));

        $username = strtolower(trim((string) $this->ask('Username')));

        $email = strtolower(trim((string) $this->ask('Email address')));

        $password = $this->secret('Password', false);

        $confirmation = $this->secret('Confirm password', false);

        // Validate input
        $validator = Validator::make([
            'full_name' => $fullName,
            'username' => $username,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'full_name' => ['required', 'string', 'min:2', 'max:80'],

            'username' => [
                'required',
                'min:3',
                'max:24',
                'regex:/^[a-zA-Z0-9._]+$/',
                'unique:admins,username',
            ],

            'email' => [
                'required',
                'email',
                'max:254',
                'unique:admins,email',
            ],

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
            $this->error('Password must not exceed 72 bytes.');

            return self::FAILURE;
        }

        // Create the Super Admin
        $admin = new Admin();

        $admin->full_name = $fullName;
        $admin->username = $username;
        $admin->email = $email;
        $admin->password = Hash::make($password);
        $admin->role = 'super_admin';
        $admin->is_active = true;

        try {
            $admin->save();
        } catch (QueryException $exception) {
            $this->error('Unable to create the account. Check database constraints.');

            return self::FAILURE;
        }

        $this->info('Super Admin created successfully.');

        $this->table(
            ['ID', 'Name', 'Username', 'Email', 'Role'],
            [[
                $admin->id,
                $admin->full_name,
                $admin->username,
                $admin->email,
                $admin->role,
            ]]
        );

        $this->warn('Two-factor authentication must be configured before dashboard access.');

        return self::SUCCESS;
    }
}
