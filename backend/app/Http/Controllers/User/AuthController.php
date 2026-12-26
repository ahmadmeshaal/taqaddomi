<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\LoginRequest;
use App\Http\Requests\User\RegisterRequest;
use App\Models\Account\User;
use App\Services\Account\AccountAccess;
use App\Services\Account\UserPassword;
use App\Services\Account\UserRecovery;
use App\Services\Account\UserSessions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, UserPassword $passwords)
    {
        abort_if(Auth::guard('web')->check(), 409);
        $data = $request->validated();
        $passwords->ensureNotCompromised($data['password']);
        $hash = $passwords->hash($data['password']);
        try {
            $user = DB::transaction(function () use ($data, $hash) {
                // Insert the already hashed user password directly: the existing model
                // hashed cast uses the global Admin bcrypt driver, which remains unchanged.
                $id = DB::table('users')->insertGetId([
                    'full_name' => $data['full_name'], 'username' => $data['username'], 'email' => $data['email'],
                    'date_of_birth' => $data['date_of_birth'], 'password' => $hash,
                    'account_visibility' => 'private', 'created_at' => now(), 'updated_at' => now(),
                ]);

                return User::findOrFail($id);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['identity' => 'The email or username is unavailable.']);
        }
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        app(UserSessions::class)->start($request, $user);
        $submitted = false;
        try {
            $submitted = app(UserRecovery::class)->sendVerification($user->id);
        } catch (HttpException $error) {
            // Account creation succeeds independently of mail transport availability.
            if (! in_array($error->getStatusCode(), [429, 503], true)) {
                throw $error;
            }
        }

        if ($request->routeIs('pages.*')) {
            return to_route('pages.dashboard');
        }

        return response()->json(['success' => true, 'data' => $this->identity($user), 'verification_submitted' => $submitted], 201)->header('Cache-Control', 'no-store, private');
    }

    public function login(LoginRequest $request, UserPassword $passwords, AccountAccess $access)
    {
        abort_if(Auth::guard('web')->check(), 409);
        $data = $request->validated();
        $identity = strtolower(trim($data['identity']));
        $user = DB::transaction(function () use ($identity, $data, $passwords, $access) {
            // Serialize remember-token issuance with administrative account invalidation.
            $user = User::where(str_contains($identity, '@') ? 'email' : 'username', $identity)->lockForUpdate()->first();
            if (! $user || ! $user->password) {
                $passwords->hash($data['password']);
            }
            if (! $user || ! $passwords->matches($data['password'], $user->password) || ! $access->permits($user)) {
                throw ValidationException::withMessages(['identity' => 'Unable to sign in with these credentials.']);
            }
            Auth::guard('web')->login($user);

            return $user;
        });
        $request->session()->regenerate();
        app(UserSessions::class)->start($request, $user, $data['remember'] ?? false);

        if ($request->routeIs('pages.*')) {
            return to_route('pages.dashboard');
        }

        return response()->json(['success' => true, 'data' => $this->identity($user)])->header('Cache-Control', 'no-store, private');
    }

    public function me(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->identity($request->user('web'))])->header('Cache-Control', 'no-store, private');
    }

    public function logout(Request $request)
    {
        app(UserSessions::class)->end($request);

        if ($request->routeIs('pages.*')) {
            return to_route('pages.login');
        }

        return response()->json(['success' => true])->header('Cache-Control', 'no-store, private');
    }

    private function identity(User $user): array
    {
        return ['id' => $user->id, 'full_name' => $user->full_name, 'username' => $user->username,
            'email' => $user->email, 'email_verified' => $user->email_verified_at !== null];
    }
}
