<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Account\User;
use App\Services\Account\AccountAccess;
use App\Services\Account\UserPassword;
use App\Services\Account\UserRecovery;
use App\Services\Account\UserSessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecoveryController extends Controller
{
    private function response(array $data = [], int $status = 200)
    {
        return response()->json(['success' => true, 'data' => $data], $status)->header('Cache-Control', 'no-store, private');
    }

    public function status(Request $request)
    {
        $user = $request->user('web');
        $remaining = $user->verification_sent_at ? max(0, 60 - (int) now()->diffInSeconds($user->verification_sent_at, true)) : 0;

        return $this->response(['verified' => $user->email_verified_at !== null, 'resend_after' => $remaining]);
    }

    public function resend(Request $request, UserRecovery $recovery)
    {
        $submitted = $recovery->sendVerification($request->user('web')->id);

        return $this->response(['submitted' => $submitted, 'resend_after' => $submitted ? 60 : 0]);
    }

    public function verify(Request $request, UserRecovery $recovery)
    {
        $data = $request->validate(['id' => ['required', 'integer', 'min:1'], 'token' => ['required', 'string', 'size:64', 'alpha_num:ascii']]);
        $recovery->verify($data['id'], $data['token']);

        return $this->response();
    }

    public function forgot(Request $request, UserRecovery $recovery)
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:254']]);
        $recovery->forgot(strtolower(trim($data['email'])));

        return $this->response(['message' => 'If eligible and mail is available, a reset email will be submitted. This response does not confirm delivery.'], 202);
    }

    public function validateReset(Request $request, UserRecovery $recovery)
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:254'], 'token' => ['required', 'string', 'size:64', 'alpha_num:ascii']]);

        return $this->response(['valid' => $recovery->validReset(strtolower(trim($data['email'])), $data['token'])]);
    }

    public function reset(Request $request, UserRecovery $recovery)
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:254'], 'token' => ['required', 'string', 'size:64', 'alpha_num:ascii'], 'password' => UserPassword::rules()]);
        $recovery->reset(strtolower(trim($data['email'])), $data['token'], $data['password']);
        if ($request->user('web')?->email === strtolower(trim($data['email']))) {
            Auth::guard('web')->setUser($request->user('web')->fresh());
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        // Do not authenticate the requester after a reset.
        return $this->response();
    }

    public function change(Request $request, UserPassword $passwords, AccountAccess $access)
    {
        $data = $request->validate(['current_password' => ['required', 'string', 'max:128'], 'password' => UserPassword::rules()]);
        $passwords->ensureNotCompromised($data['password']);
        $hash = $passwords->hash($data['password']);
        DB::transaction(function () use ($request, $data, $hash, $passwords, $access) {
            $user = User::lockForUpdate()->findOrFail($request->user('web')->id);
            abort_unless($access->permits($user, (int) $request->session()->get('user_auth_version')), 403);
            abort_unless(app(UserSessions::class)->check($request), 401);
            if (! $passwords->matches($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'Current password is incorrect.']);
            }
            DB::table('users')->where('id', $user->id)->update(['password' => $hash, 'updated_at' => now()]);
            $access->invalidateLocked($user);
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            Auth::guard('web')->setUser($user->refresh());
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $user->refresh();
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            app(UserSessions::class)->start($request, $user);
        });

        return $this->response();
    }
}
