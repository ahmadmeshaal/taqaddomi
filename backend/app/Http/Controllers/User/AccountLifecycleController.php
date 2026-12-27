<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Account\User;
use App\Notifications\UserAccountNotice;
use App\Services\Account\AccountAccess;
use App\Services\Account\PersonalExportFiles;
use App\Services\Account\UserAccountProof;
use App\Services\Account\UserPassword;
use App\Services\Account\UserProfiles;
use App\Services\Account\UserRelationships;
use App\Services\Account\UserSessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AccountLifecycleController extends Controller
{
    public function change(Request $request, UserAccountProof $proof)
    {
        $data = $request->validate(['action' => ['required', 'in:deactivate,delete'], 'confirmation' => ['required', 'string'],
            'acknowledged' => ['required', 'accepted'], 'current_password' => ['nullable', 'string', 'max:128']]);
        abort_unless($data['confirmation'] === ($data['action'] === 'delete' ? 'DELETE' : 'DEACTIVATE'), 422);
        DB::transaction(function () use ($request, $proof, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user('web')->id);
            abort_unless(app(UserSessions::class)->check($request), 401);
            $proof->verify($request, $user);
            $user->forceFill($data['action'] === 'delete'
                ? ['account_status' => 'pending_deletion', 'deletion_requested_at' => now()]
                : ['account_status' => 'deactivated', 'deactivated_at' => now()])->save();
            app(UserRelationships::class)->clearLocked($user);
            app(AccountAccess::class)->invalidateLocked($user);
            DB::table('reminders')->where('user_id', $user->id)->update(['is_active' => false, 'next_run_at' => null]);
            $settings = app(UserProfiles::class)->settings($user);
            $settings->forceFill(['notification_preferences' => array_replace($settings->notification_preferences, ['reminders' => false, 'security' => true])])->save();
            // Export workers recheck state under the same user lock before publishing.
            app(PersonalExportFiles::class)->expireForUser($user->id);
            $this->notice($user, $data['action'] === 'delete' ? 'deletion_requested' : 'account_deactivated');
        });
        app(UserSessions::class)->forgetRemember();
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['data' => ['signed_out' => true, 'permanent_deletion_available' => false]]);
    }

    public function prove(Request $request)
    {
        abort_if($request->user('web'), 409);
        $data = $request->validate(['identity' => ['required', 'string', 'max:254'], 'password' => ['required', 'string', 'max:128']]);
        $identity = strtolower(trim($data['identity']));
        $user = User::where(str_contains($identity, '@') ? 'email' : 'username', $identity)->first();
        abort_unless($user && app(UserPassword::class)->matches($data['password'], $user->password)
            && app(AccountAccess::class)->voluntaryStatus($user), 422);
        $request->session()->regenerate(true);
        $request->session()->put('user_lifecycle_proof', ['id' => $user->id, 'version' => $user->auth_version, 'expires' => now()->addMinutes(5)->timestamp]);

        return $this->status($request);
    }

    public function status(Request $request)
    {
        abort_if($request->user('web'), 409);
        $proof = $request->session()->get('user_lifecycle_proof');
        abort_unless(is_array($proof) && $proof['expires'] > now()->timestamp, 401);
        $user = User::findOrFail($proof['id']);
        abort_unless($user->auth_version === $proof['version'] && app(AccountAccess::class)->voluntaryStatus($user), 401);

        return response()->json(['data' => ['status' => app(AccountAccess::class)->voluntaryStatus($user),
            'can_restore' => app(AccountAccess::class)->voluntaryStatus($user) === 'deactivated' || (bool) $user->deletion_requested_at?->copy()->addDays(config('user_auth.deletion_cancellation_days'))->isFuture(),
            'cancellation_deadline' => $user->deletion_requested_at?->copy()->addDays(config('user_auth.deletion_cancellation_days'))->toIso8601String(),
            'permanent_deletion_available' => false, 'visibility' => $user->account_visibility]]);
    }

    public function restore(Request $request)
    {
        abort_if($request->user('web'), 409);
        $data = $request->validate(['confirmation' => ['required', 'in:REACTIVATE,CANCEL DELETION'], 'reviewed_visibility' => ['required', 'accepted']]);
        DB::transaction(function () use ($request, $data) {
            $proof = $request->session()->get('user_lifecycle_proof');
            abort_unless(is_array($proof) && $proof['expires'] > now()->timestamp, 401);
            $user = User::lockForUpdate()->findOrFail($proof['id']);
            abort_unless($user->auth_version === $proof['version'], 401);
            $status = app(AccountAccess::class)->voluntaryStatus($user);
            abort_if(in_array($user->account_status, ['suspended', 'banned']), 403);
            abort_unless(($status === 'deactivated' && $data['confirmation'] === 'REACTIVATE')
                || ($status === 'pending_deletion' && $data['confirmation'] === 'CANCEL DELETION'
                    && $user->deletion_requested_at?->copy()->addDays(config('user_auth.deletion_cancellation_days'))->isFuture()), 409);
            // Clear only voluntary state. Never erase administrative actions/restrictions.
            app(UserProfiles::class)->makeContentPrivate($user);
            // Also clear legacy follows from accounts deactivated before U07.
            app(UserRelationships::class)->clearLocked($user);
            $user->forceFill(['account_status' => 'active', 'deactivated_at' => null, 'deletion_requested_at' => null, 'account_visibility' => 'private'])->save();
            if (! app(AccountAccess::class)->permits($user)) {
                abort(403);
            }
            app(AccountAccess::class)->invalidateLocked($user);
            $request->session()->forget('user_lifecycle_proof');
            $this->notice($user, 'account_reactivated');
        });

        return response()->json(['data' => ['restored' => true, 'login_required' => true]]);
    }

    private function notice(User $user, string $event): void
    {
        DB::table('security_events')->insert(['user_id' => $user->id, 'event_type' => $event, 'occurred_at' => now()]);
        $user->notify(new UserAccountNotice($event));
    }
}
