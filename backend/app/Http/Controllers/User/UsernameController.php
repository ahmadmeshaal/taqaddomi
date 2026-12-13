<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Account\User;
use App\Notifications\UserAccountNotice;
use App\Services\Account\UserAccountProof;
use App\Services\Account\UserSessions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UsernameController extends Controller
{
    public function update(Request $request, UserAccountProof $proof)
    {
        $request->merge(['username' => strtolower(trim((string) $request->input('username')))]);
        $data = $request->validate(['username' => ['required', 'regex:/^[a-z0-9._]{3,24}$/D'], 'current_password' => ['nullable', 'string', 'max:128']]);
        try {
            DB::transaction(function () use ($request, $proof, $data) {
                $user = User::lockForUpdate()->findOrFail($request->user('web')->id);
                abort_unless(app(UserSessions::class)->check($request), 401);
                $proof->verify($request, $user);
                abort_if($user->username_changed_at?->gt(now()->subDays(30)), 409);
                $name = $data['username'];
                $blocked = ['admin', 'administrator', 'super_admin', 'root', 'support', 'taqaddomi', 'system', 'api', 'login', 'register', 'settings', 'dashboard'];
                if (in_array($name, $blocked) || User::where('username', $name)->exists()) {
                    throw ValidationException::withMessages(['username' => 'Username is unavailable.']);
                }
                DB::table('username_registry')->where('username', $name)->where('status', 'reserved')->where('reserved_until', '<=', now())->delete();
                if (DB::table('username_registry')->where('username', $name)->exists()) {
                    throw ValidationException::withMessages(['username' => 'Username is unavailable.']);
                }
                $oldClaim = DB::table('username_registry')->where('username', $user->username)->lockForUpdate()->first();
                abort_if($oldClaim && ($oldClaim->user_id != $user->id || $oldClaim->status !== 'active'), 409);
                DB::table('username_registry')->updateOrInsert(['username' => $user->username], ['user_id' => $user->id, 'status' => 'reserved', 'reserved_until' => now()->addDays(90), 'updated_at' => now()]);
                DB::table('username_registry')->insert(['username' => $name, 'user_id' => $user->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
                $user->forceFill(['username' => $name, 'username_changed_at' => now()])->save();
                DB::table('security_events')->insert(['user_id' => $user->id, 'event_type' => 'username_changed', 'occurred_at' => now()]);
                $user->notify(new UserAccountNotice('username_changed'));
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => 'Username is unavailable.']);
        }

        return response()->json(['data' => ['username' => $data['username']]]);
    }
}
