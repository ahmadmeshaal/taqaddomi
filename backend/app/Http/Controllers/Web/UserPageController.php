<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class UserPageController extends Controller
{
    public function google(Request $request)
    {
        $profile = $request->session()->get('user_google_pending');
        abort_unless(! $request->user('web') && is_array($profile) && $profile['expires'] > now()->timestamp, 410);

        return view('user.auth.google', ['fullName' => $profile['full_name'], 'email' => $profile['email']]);
    }

    public function security(Request $request, \App\Services\Account\UserSessions $sessions)
    {
        $user = $request->user('web');

        return view('user.auth.security', [
            'devices' => $sessions->listing($request),
            'connected' => $user->identities()->where('provider', 'google')->exists(),
            'hasPassword' => $user->password !== null,
        ]);
    }

    public function preferences(Request $request)
    {
        $values = $request->validate(['locale' => 'required|in:ar,en', 'theme' => 'required|in:system,light,dark']);
        if ($user = $request->user('web')) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($user, $values, $request) {
                $locked = \App\Models\Account\User::lockForUpdate()->findOrFail($user->id);
                abort_unless(app(\App\Services\Account\AccountAccess::class)->permits($locked, (int) $request->session()->get('user_auth_version')), 403);
                app(\App\Services\Account\UserProfiles::class)->settings($locked)->fill($values)->save();
            });
        }
        $request->session()->put(['user_locale' => $values['locale'], 'user_theme' => $values['theme']]);

        $previous = url()->previous();
        if (str_starts_with($previous, $request->getSchemeAndHttpHost().'/')) {
            return redirect()->to($previous);
        }

        return to_route($request->user('web') ? 'pages.dashboard' : 'pages.login');
    }

    public function login(Request $request)
    {
        return $this->credentials($request, false);
    }

    public function register(Request $request)
    {
        return $this->credentials($request, true);
    }

    private function credentials(Request $request, bool $register)
    {
        if ($request->user('web')) {
            return to_route('pages.dashboard');
        }

        return view('user.auth.credentials', compact('register'));
    }
}
