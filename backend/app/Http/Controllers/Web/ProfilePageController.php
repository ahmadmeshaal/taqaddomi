<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\ProfileUpdateRequest;
use App\Models\Account\User;
use App\Services\Account\UserProfiles;
use Illuminate\Http\Request;

class ProfilePageController extends Controller
{
    public function show(Request $request, UserProfiles $profiles)
    {
        return view('user.profile', ['owner' => true, 'profile' => $profiles->profile($request->user('web'), true)]);
    }

    public function publicProfile(Request $request, string $username, UserProfiles $profiles)
    {
        $user = User::where('username', $username)->firstOrFail();
        abort_unless($profiles->publiclyVisible($user, $request->user('web')), 404);

        return view('user.public-profile', ['owner' => false, 'profile' => $profiles->profile($user)]);
    }

    public function settings(Request $request, UserProfiles $profiles)
    {
        $user = $request->user('web');

        return view('user.settings', ['settings' => $profiles->settings($user), 'profile' => $profiles->profile($user, true), 'adult' => $user->isAdult(),
            'exports' => \App\Models\Account\DataExport::where('user_id', $user->id)->latest('id')->limit(20)->get(['id', 'status', 'expires_at'])]);
    }

    public function onboarding(Request $request, UserProfiles $profiles)
    {
        $user = $request->user('web');
        $state = $profiles->settings($user)->onboarding_state ?? [];

        return view('user.onboarding', ['categories' => \App\Models\Tracking\Category::active()->orderBy('id')->get(['id', 'name_en', 'name_ar']),
            'selected' => $user->interests()->pluck('categories.id')->all(),
            'terminal' => (bool) (($state['completed'] ?? false) || ($state['skipped'] ?? false))]);
    }

    public function update(ProfileUpdateRequest $request, UserProfiles $profiles)
    {
        $profiles->update($request->user('web'), $request->validated());

        return to_route('pages.profile')->with('status', 'Profile saved');
    }
}
