<?php

namespace App\Services\Account;

use App\Models\Account\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UserAccountProof
{
    public function verify(Request $request, User $user): void
    {
        $password = $request->input('current_password');
        if (is_string($password) && strlen($password) <= 128 && app(UserPassword::class)->matches($password, $user->password)) {
            return;
        }
        $proof = $request->session()->pull('user_sensitive_proof');
        if (is_array($proof) && $proof['id'] === $user->id && $proof['version'] === $user->auth_version
            && $proof['device'] === $request->session()->get('user_device') && $proof['expires'] > now()->timestamp) {
            return;
        }
        throw ValidationException::withMessages(['current_password' => 'Confirm your identity again using your password or Google.']);
    }
}
