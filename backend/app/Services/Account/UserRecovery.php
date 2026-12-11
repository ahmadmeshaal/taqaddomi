<?php

namespace App\Services\Account;

use App\Models\Account\User;
use App\Notifications\UserAuthLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class UserRecovery
{
    private function deliver(User $user, string $purpose, array $parameters): void
    {
        $transport = config('mail.mailers.'.config('mail.default').'.transport');
        abort_unless(in_array($transport, ['smtp', 'sendmail', 'ses', 'ses-v2', 'mailgun', 'postmark', 'resend'], true)
            || ($transport === 'array' && ! app()->isProduction()), 503);
        // Fragments stay out of HTTP access logs; the React page submits the token by POST.
        $url = rtrim(config('user_auth.frontend_url'), '/').'/'.($purpose === 'verify' ? 'verify-email' : 'reset-password').'#'.http_build_query($parameters);
        try {
            $user->notify(new UserAuthLink($purpose, $url));
        } catch (\Throwable) {
            abort(503, 'Mail submission is temporarily unavailable.');
        }
    }

    public function sendVerification(int $id, ?string $reminder = null): bool
    {
        return DB::transaction(function () use ($id, $reminder) {
            $user = User::lockForUpdate()->findOrFail($id);
            if ($user->email_verified_at || ($reminder && $user->{$reminder})) {
                return false;
            }
            abort_if($user->verification_sent_at && now()->diffInSeconds($user->verification_sent_at, true) < 60, 429);
            $token = Str::random(64);
            $this->deliver($user, 'verify', ['id' => $user->id, 'token' => $token]);
            $values = ['verification_token_hash' => hash('sha256', $token), 'verification_purpose' => 'email_verification',
                'verification_expires_at' => now()->addDay(), 'verification_sent_at' => now()];
            if ($reminder) {
                $values[$reminder] = now();
            }
            $user->forceFill($values)->save();

            return true;
        });
    }

    public function verify(int $id, string $token): void
    {
        DB::transaction(function () use ($id, $token) {
            $user = User::lockForUpdate()->find($id);
            abort_unless($user && ! $user->email_verified_at && $user->verification_purpose === 'email_verification'
                && $user->verification_expires_at?->isFuture() && $user->verification_token_hash
                && hash_equals($user->verification_token_hash, hash('sha256', $token)), 422);
            $user->forceFill(['email_verified_at' => now(), 'verification_token_hash' => null, 'verification_purpose' => null, 'verification_expires_at' => null])->save();
        });
    }

    public function forgot(string $email): void
    {
        // Always return the same public response, including mail failure and unknown accounts.
        try {
            DB::transaction(function () use ($email) {
                $user = User::where('email', $email)->lockForUpdate()->first();
                if (! $user) {
                    return;
                }
                $repository = Password::broker()->getRepository();
                if ($repository->recentlyCreatedToken($user)) {
                    return;
                }
                $token = $repository->create($user);
                $this->deliver($user, 'reset', ['email' => $user->email, 'token' => $token]);
            });
        } catch (HttpException $error) {
            if ($error->getStatusCode() !== 503) {
                throw $error;
            }
        }
    }

    public function validReset(string $email, string $token): bool
    {
        $user = User::where('email', $email)->first();

        return $user && Password::broker()->getRepository()->exists($user, $token);
    }

    public function reset(string $email, string $token, string $password): void
    {
        $passwords = app(UserPassword::class);
        $passwords->ensureNotCompromised($password);
        $hash = $passwords->hash($password);
        DB::transaction(function () use ($email, $token, $hash) {
            $user = User::where('email', $email)->lockForUpdate()->first();
            if ($user) {
                DB::table('password_reset_tokens')->where('email', $email)->lockForUpdate()->first();
            }
            abort_unless($user && Password::broker()->getRepository()->exists($user, $token), 422);
            DB::table('users')->where('id', $user->id)->update(['password' => $hash, 'updated_at' => now()]);
            app(AccountAccess::class)->invalidateLocked($user);
            Password::broker()->getRepository()->delete($user);
        });
    }
}
