<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\GoogleCompleteRequest;
use App\Models\Account\User;
use App\Services\Account\AccountAccess;
use App\Services\Account\GoogleAccounts;
use App\Services\Account\UserSessions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;

class GoogleController extends Controller
{
    public function redirect(Request $request, GoogleAccounts $accounts)
    {
        $data = $request->validate(['intent' => ['required', 'in:login,link,prove,recover'], 'remember' => ['sometimes', 'boolean']]);
        abort_unless(config('services.google.client_id') && config('services.google.client_secret') && config('services.google.redirect'), 503);
        if ($data['intent'] === 'link') {
            abort_unless($request->user('web'), 401);
            DB::transaction(fn () => $accounts->requirePassword($request));
        } elseif ($data['intent'] === 'prove') {
            abort_unless($request->user('web'), 401);
        } else {
            abort_if($request->user('web'), 409);
        }
        $request->session()->forget('user_google_pending');
        $request->session()->put('user_oauth', [
            'intent' => $data['intent'], 'user_id' => $request->user('web')?->id,
            'version' => $request->user('web')?->auth_version, 'device' => $request->session()->get('user_device'),
            'remember' => $data['remember'] ?? false, 'expires' => now()->addMinutes($data['intent'] === 'link' ? 5 : 10)->timestamp,
        ]);
        $url = $this->provider()->redirect()->getTargetUrl();

        return response()->json(['data' => ['url' => $url]]);
    }

    private function provider(): GoogleProvider
    {
        // Keep Socialite's session state check enabled; PKCE binds the code exchange as well.
        return Socialite::buildProvider(GoogleProvider::class, config('services.google'))->enablePKCE()
            ->scopes(['openid', 'profile', 'email'])->with(['prompt' => 'select_account']);
    }

    public function callback(Request $request, GoogleAccounts $accounts)
    {
        $context = $request->session()->pull('user_oauth');
        try {
            abort_unless(is_array($context) && $context['expires'] > now()->timestamp
                && $context['user_id'] === $request->user('web')?->id, 422);
            abort_if($request->has('error') || ! is_string($request->query('code')) || $request->query('code') === '', 422);
            $google = $this->provider()->user();
            $raw = $google->getRaw();
            $subject = $google->getId();
            $email = strtolower(trim((string) $google->getEmail()));
            abort_unless(is_string($subject) && preg_match('/^[A-Za-z0-9_-]{1,255}$/D', $subject)
                && ($raw['sub'] ?? null) === $subject && ($raw['email_verified'] ?? false) === true
                && Validator::make(['email' => $email], ['email' => 'required|email:rfc|max:254'])->passes(), 422);
            $profile = ['subject' => $subject, 'email' => $email,
                // Google is authoritative for Gmail and verified Workspace domains, not arbitrary third-party mailboxes.
                'trusted_email' => str_ends_with($email, '@gmail.com') || str_ends_with($email, '@googlemail.com') || ! empty($raw['hd']),
                'full_name' => mb_substr((string) $google->getName(), 0, 80), 'remember' => $context['remember']];
            if (in_array($context['intent'], ['prove', 'recover'])) {
                $identity = DB::table('user_identities')->where('provider', 'google')->where('provider_user_id', $subject)->first();
                abort_unless($identity, 422);
                $user = User::findOrFail($identity->user_id);
                if ($context['intent'] === 'prove') {
                    abort_unless($context['user_id'] === $user->id && $context['version'] === $user->auth_version
                        && $context['device'] === $request->session()->get('user_device')
                        && app(UserSessions::class)->check($request), 403);
                    $request->session()->put('user_sensitive_proof', ['id' => $user->id, 'version' => $user->auth_version,
                        'device' => $context['device'], 'expires' => now()->addMinutes(5)->timestamp]);

                    return $this->destination('/app/settings?identity=confirmed');
                }
                abort_unless(app(AccountAccess::class)->voluntaryStatus($user), 422);
                $request->session()->regenerate(true);
                $request->session()->put('user_lifecycle_proof', ['id' => $user->id, 'version' => $user->auth_version, 'expires' => now()->addMinutes(5)->timestamp]);

                return $this->destination('/account/recover');
            }
            if ($context['intent'] === 'link') {
                $accounts->link($request, $profile, $context);

                return $this->destination('/account/security?google=connected');
            }
            if ($accounts->login($request, $subject, $context['remember'])) {
                return $this->destination('/app');
            }
            abort_if(User::where('email', $email)->exists(), 409);
            $request->session()->regenerate(true);
            $request->session()->put('user_google_pending', $profile + ['expires' => now()->addMinutes(10)->timestamp]);

            return $this->destination('/google/complete');
        } catch (\Throwable) {
            // Provider exceptions can contain authorization codes/tokens; never log or reflect them.
            $request->session()->forget(['state', 'code_verifier', 'user_google_pending']);

            return $this->destination('/google/error');
        }
    }

    private function destination(string $path)
    {
        return redirect()->away(rtrim(config('user_auth.frontend_url'), '/').$path)
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function pending(Request $request)
    {
        $profile = $request->session()->get('user_google_pending');
        abort_unless(! $request->user('web') && is_array($profile) && $profile['expires'] > now()->timestamp, 410);

        return response()->json(['data' => ['full_name' => $profile['full_name'], 'email' => $profile['email']]]);
    }

    public function complete(GoogleCompleteRequest $request, GoogleAccounts $accounts)
    {
        $this->pending($request);
        try {
            $accounts->complete($request, $request->session()->get('user_google_pending'), $request->validated());
        } catch (UniqueConstraintViolationException) {
            abort(409);
        }

        return response()->json(['success' => true]);
    }

    public function connection(Request $request)
    {
        return response()->json(['data' => ['connected' => $request->user('web')->identities()->where('provider', 'google')->exists(),
            'has_password' => $request->user('web')->password !== null]]);
    }

    public function disconnect(Request $request, GoogleAccounts $accounts)
    {
        $accounts->disconnect($request);

        return response()->json(['success' => true]);
    }
}
