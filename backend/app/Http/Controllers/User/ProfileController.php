<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\ProfileUpdateRequest;
use App\Models\Account\User;
use App\Models\Tracking\Category;
use App\Services\Account\AccountAccess;
use App\Services\Account\UserProfiles;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function show(Request $request, UserProfiles $profiles)
    {
        return response()->json(['data' => $profiles->profile($request->user('web'), true)]);
    }

    public function update(ProfileUpdateRequest $request, UserProfiles $profiles)
    {
        return response()->json(['data' => $profiles->profile($profiles->update($request->user('web'), $request->validated()), true)]);
    }

    public function publicProfile(Request $request, string $username, UserProfiles $profiles)
    {
        $user = User::where('username', $username)->firstOrFail();
        abort_unless($profiles->publiclyVisible($user, $request->user('web')), 404);

        return response()->json(['data' => $profiles->profile($user)]);
    }

    public function categories()
    {
        return response()->json(['data' => Category::active()->orderBy('id')->get(['id', 'name_ar', 'name_en', 'icon'])]);
    }

    public function settings(Request $request, UserProfiles $profiles)
    {
        $settings = $profiles->settings($request->user('web'));

        $data = $settings->only(['locale', 'theme', 'timezone', 'messaging_privacy', 'notification_preferences', 'onboarding_state']);
        $data['deletion_cancellation_days'] = config('user_auth.deletion_cancellation_days');
        $proof = $request->session()->get('user_sensitive_proof');
        $validProof = is_array($proof) && $proof['id'] === $request->user('web')->id && $proof['version'] === $request->user('web')->auth_version
            && $proof['device'] === $request->session()->get('user_device') && $proof['expires'] > now()->timestamp;
        $data['identity_confirmation_expires_at'] = $validProof ? Carbon::createFromTimestamp($proof['expires'])->toIso8601String() : null;

        return response()->json(['data' => $data]);
    }

    public function updateSettings(Request $request, UserProfiles $profiles)
    {
        $data = $request->validate(['locale' => ['sometimes', 'in:en,ar'], 'theme' => ['sometimes', 'in:light,dark,system'],
            'timezone' => ['sometimes', 'timezone:all'], 'messaging_privacy' => ['sometimes', 'in:everyone,followers,nobody'],
            'notification_preferences' => ['sometimes', 'array:social,messages,security,reminders,marketing'],
            'notification_preferences.*' => ['boolean']]);
        if (! $request->user('web')->isAdult() && isset($data['messaging_privacy']) && $data['messaging_privacy'] !== 'nobody') {
            abort(422, 'Messaging remains disabled for this account.');
        }
        if (isset($data['notification_preferences'])) {
            $data['notification_preferences'] = array_replace($profiles->settings($request->user('web'))->notification_preferences, $data['notification_preferences'], ['security' => true]);
        }
        DB::transaction(function () use ($request, $profiles, $data) {
            $locked = User::lockForUpdate()->findOrFail($request->user('web')->id);
            abort_unless(app(AccountAccess::class)->permits($locked, $request->user('web')->auth_version), 403);
            $profiles->settings($request->user('web'))->fill($data)->save();
        });

        return $this->settings($request, $profiles);
    }

    public function onboarding(Request $request, UserProfiles $profiles)
    {
        $data = $request->validate(['action' => ['required', 'in:save,complete,skip'], 'current_step' => ['sometimes', 'integer', 'between:0,2'],
            'interests' => ['sometimes', 'array', 'max:10'], 'interests.*' => ['integer', 'distinct', Rule::exists('categories', 'id')->where('is_active', true)]]);
        DB::transaction(function () use ($request, $profiles, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user('web')->id);
            abort_unless(app(AccountAccess::class)->permits($user, $request->user('web')->auth_version), 403);
            $settings = $profiles->settings($user);
            $state = $settings->onboarding_state;
            if (($state['completed'] ?? false) || ($state['skipped'] ?? false)) {
                abort_unless(($data['action'] === 'complete' && ($state['completed'] ?? false))
                    || ($data['action'] === 'skip' && ($state['skipped'] ?? false)), 409);

                return;
            }
            if (array_key_exists('interests', $data)) {
                $profiles->setInterests($user, $data['interests']);
            }
            $settings->forceFill(['onboarding_state' => ['current_step' => $data['current_step'] ?? ($state['current_step'] ?? 0),
                'completed' => $data['action'] === 'complete' || ($state['completed'] ?? false),
                'skipped' => $data['action'] === 'skip' || ($state['skipped'] ?? false), 'dismissed' => $data['action'] !== 'save']])->save();
        });

        return $this->settings($request, $profiles);
    }

    public function interests(Request $request, UserProfiles $profiles)
    {
        $data = $request->validate(['interests' => ['present', 'array', 'max:10'], 'interests.*' => ['integer', 'distinct', Rule::exists('categories', 'id')->where('is_active', true)]]);
        DB::transaction(function () use ($request, $data, $profiles) {
            $user = User::lockForUpdate()->findOrFail($request->user('web')->id);
            abort_unless(app(AccountAccess::class)->permits($user, $request->user('web')->auth_version), 403);
            $profiles->setInterests($user, $data['interests']);
        });

        return $this->show($request, $profiles);
    }
}
