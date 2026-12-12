<?php

namespace App\Services\Account;

use App\Models\Account\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GoogleAccounts
{
    public function requirePassword(Request $request): User
    {
        $data = $request->validate(['current_password' => ['required', 'string', 'max:128']]);
        $user = User::lockForUpdate()->findOrFail($request->user('web')?->id);
        abort_unless(app(UserSessions::class)->check($request), 401);
        if (! app(UserPassword::class)->matches($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Current password is incorrect.']);
        }

        return $user;
    }

    public function login(Request $request, string $subject, bool $remember = false): bool
    {
        $identity = DB::table('user_identities')->where('provider', 'google')->where('provider_user_id', $subject)->first();
        if (! $identity) {
            return false;
        }
        DB::transaction(function () use ($request, $identity, $subject, $remember) {
            $user = User::lockForUpdate()->findOrFail($identity->user_id);
            abort_unless(DB::table('user_identities')->where('user_id', $user->id)->where('provider', 'google')->where('provider_user_id', $subject)->exists(), 409);
            $this->signIn($request, $user, $remember);
        });

        return true;
    }

    public function signIn(Request $request, User $user, bool $remember = false): void
    {
        abort_unless(app(AccountAccess::class)->permits($user), 403);
        Auth::guard('web')->login($user);
        $request->session()->regenerate(true);
        app(UserSessions::class)->start($request, $user, $remember);
    }

    public function complete(Request $request, array $profile, array $data): void
    {
        DB::transaction(function () use ($request, $profile, $data) {
            abort_if(DB::table('user_identities')->where('provider', 'google')->where('provider_user_id', $profile['subject'])->exists()
                || User::where('email', $profile['email'])->exists(), 409);
            $id = DB::table('users')->insertGetId([
                'full_name' => $data['full_name'], 'username' => $data['username'], 'date_of_birth' => $data['date_of_birth'],
                'email' => $profile['email'], 'password' => null, 'account_visibility' => 'private',
                'email_verified_at' => $profile['trusted_email'] ? now() : null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->insertIdentity($id, $profile);
            $request->session()->forget('user_google_pending');
            $this->signIn($request, User::findOrFail($id), $profile['remember']);
        });
    }

    public function link(Request $request, array $profile, array $context): void
    {
        DB::transaction(function () use ($request, $profile, $context) {
            $user = User::lockForUpdate()->findOrFail($context['user_id']);
            abort_unless(app(UserSessions::class)->check($request) && $user->auth_version === $context['version']
                && $request->session()->get('user_device') === $context['device'], 403);
            // No email-based account merging; the current account explicitly authorized this link.
            abort_if(DB::table('user_identities')->where('provider', 'google')->where(fn ($q) => $q->where('provider_user_id', $profile['subject'])->orWhere('user_id', $user->id))->exists(), 409);
            $this->insertIdentity($user->id, $profile);
            app(UserSessions::class)->rotate($request);
        });
    }

    public function disconnect(Request $request): void
    {
        DB::transaction(function () use ($request) {
            $user = User::lockForUpdate()->findOrFail($request->user('web')->id);
            abort_unless($user->password, 409); // A Google-only account must establish a password first.
            $this->requirePassword($request);
            abort_unless(DB::table('user_identities')->where('user_id', $user->id)->where('provider', 'google')->delete(), 404);
            app(AccountAccess::class)->invalidateLocked($user);
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $this->signIn($request, $user->refresh());
        });
    }

    private function insertIdentity(int $id, array $profile): void
    {
        DB::table('user_identities')->insert(['user_id' => $id, 'provider' => 'google',
            'provider_user_id' => $profile['subject'], 'provider_email' => $profile['email'], 'created_at' => now(), 'updated_at' => now()]);
    }
}
