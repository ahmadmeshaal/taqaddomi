<?php

namespace App\Services\Account;

use App\Models\Account\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserSessions
{
    public const REMEMBER_COOKIE = 'taqaddomi_user_remember';

    public function sessionHash(Request $request): string
    {
        return hash_hmac('sha256', $request->session()->getId(), app('encrypter')->getKey());
    }

    public function start(Request $request, User $user, bool $remember = false): void
    {
        DB::transaction(function () use ($request, $user, $remember) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            abort_unless(app(AccountAccess::class)->permits($locked, (int) $request->session()->get('user_auth_version')), 403);
            $id = (string) Str::uuid();
            $secret = $remember ? Str::random(64) : null;
            DB::table('user_auth_devices')->insert([
                'id' => $id, 'user_id' => $user->id, 'session_hash' => $this->sessionHash($request),
                'auth_version' => $locked->auth_version, 'device' => $this->device((string) $request->userAgent()),
                'authenticated_at' => now(), 'last_active_at' => now(), 'expires_at' => now()->addDays(7),
                'remember_hash' => $secret ? hash('sha256', $secret) : null,
                'remember_expires_at' => $secret ? now()->addDays(30) : null,
            ]);
            $request->session()->put('user_device', $id);
            $this->forgetRemember();
            if ($secret) {
                Cookie::queue(Cookie::make(self::REMEMBER_COOKIE, $id.'.'.$secret, 30 * 24 * 60, '/api/v1/user', null,
                    app()->isProduction() || config('session.secure'), true, false, 'lax'));
            }
        });
    }

    public function check(Request $request): bool
    {
        $user = $request->user('web');
        if (! $user) {
            return false;
        }

        return DB::transaction(function () use ($request, $user) {
            $locked = User::lockForUpdate()->find($user->id);
            if (! $locked || ! app(AccountAccess::class)->permits($locked, (int) $request->session()->get('user_auth_version', 1))) {
                $request->attributes->set('user_account_denied', true);

                return false;
            }
            if (! $request->session()->has('user_device')) {
                // One-time enrollment of existing valid U01.1/U01.2 sessions, never legacy recaller cookies.
                $request->session()->put('user_auth_version', $locked->auth_version);
                $this->start($request, $locked);
            }
            $device = DB::table('user_auth_devices')->where('id', $request->session()->get('user_device'))->lockForUpdate()->first();
            if (! $device || $device->revoked_at || $device->user_id != $user->id || $device->auth_version != $locked->auth_version
                || ! hash_equals($device->session_hash, $this->sessionHash($request))
                || Carbon::parse($device->expires_at)->lte(now()) || Carbon::parse($device->last_active_at)->lte(now()->subDay())) {
                return false;
            }
            DB::table('user_auth_devices')->where('id', $device->id)->update(['last_active_at' => now()]);

            return true;
        });
    }

    public function restore(Request $request): void
    {
        $cookie = $request->cookie(self::REMEMBER_COOKIE);
        if (! is_string($cookie) || ! preg_match('/^([a-f0-9-]{36})\.([A-Za-z0-9]{64})$/D', $cookie, $parts)) {
            return;
        }
        $this->forgetRemember();
        $candidate = DB::table('user_auth_devices')->where('id', $parts[1])->first();
        if (! $candidate) {
            return;
        }
        DB::transaction(function () use ($request, $candidate, $parts) {
            $user = User::lockForUpdate()->find($candidate->user_id);
            $device = DB::table('user_auth_devices')->where('id', $candidate->id)->lockForUpdate()->first();
            if (! $user || ! $device || $device->revoked_at || ! $device->remember_hash || ! $device->remember_expires_at
                || Carbon::parse($device->remember_expires_at)->lte(now())
                || ! hash_equals($device->remember_hash, hash('sha256', $parts[2]))
                || ! app(AccountAccess::class)->permits($user, (int) $device->auth_version)) {
                return;
            }
            // A browser restart gets a new session. The original 30-day grant is not extended.
            Auth::guard('web')->login($user);
            $request->session()->regenerate(true);
            $request->session()->put('user_device', $device->id);
            $secret = Str::random(64);
            DB::table('user_auth_devices')->where('id', $device->id)->update([
                'session_hash' => $this->sessionHash($request), 'authenticated_at' => now(),
                'last_active_at' => now(), 'expires_at' => now()->addDays(7), 'remember_hash' => hash('sha256', $secret),
            ]);
            $minutes = max(1, (int) now()->diffInMinutes(Carbon::parse($device->remember_expires_at)));
            Cookie::queue(Cookie::make(self::REMEMBER_COOKIE, $parts[1].'.'.$secret, $minutes, '/api/v1/user', null,
                app()->isProduction() || config('session.secure'), true, false, 'lax'));
        });
    }

    public function forgetRemember(): void
    {
        Cookie::queue(Cookie::forget(self::REMEMBER_COOKIE, '/api/v1/user'));
    }

    public function rotate(Request $request): void
    {
        // The caller holds the user/device locks; retain the original absolute expiration.
        $request->session()->regenerate(true);
        abort_unless(DB::table('user_auth_devices')->where('id', $request->session()->get('user_device'))
            ->where('user_id', $request->user('web')->id)->whereNull('revoked_at')
            ->update(['session_hash' => $this->sessionHash($request)]) === 1, 401);
    }

    public function end(Request $request): void
    {
        DB::table('user_auth_devices')->where('id', $request->session()->get('user_device'))
            ->where('user_id', $request->user('web')?->id)->where('session_hash', $this->sessionHash($request))
            ->update(['revoked_at' => now(), 'remember_hash' => null]);
        $this->forgetRemember();
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public function listing(Request $request): array
    {
        return DB::table('user_auth_devices')->where('user_id', $request->user('web')->id)->whereNull('revoked_at')
            ->where('auth_version', $request->user('web')->auth_version)->where('expires_at', '>', now())
            ->where('last_active_at', '>', now()->subDay())->orderByDesc('last_active_at')->get()
            ->map(fn ($row) => ['id' => $row->id, 'device' => $row->device,
                'is_current' => $row->id === $request->session()->get('user_device'),
                'authenticated_at' => Carbon::parse($row->authenticated_at)->toIso8601String(),
                'last_active_at' => Carbon::parse($row->last_active_at)->toIso8601String(),
                'expires_at' => Carbon::parse($row->expires_at)->toIso8601String(),
                'remembered' => $row->remember_hash !== null && Carbon::parse($row->remember_expires_at)->isFuture()])->all();
    }

    public function revoke(Request $request, ?string $id): bool
    {
        return DB::transaction(function () use ($request, $id) {
            // Lock order matches password/account invalidation: user first, then devices.
            User::lockForUpdate()->findOrFail($request->user('web')->id);
            abort_unless($this->check($request), 401);
            $query = DB::table('user_auth_devices')->where('user_id', $request->user('web')->id)->whereNull('revoked_at');
            if ($id !== null) {
                abort_unless((clone $query)->where('id', $id)->exists(), 404);
                $query->where('id', $id);
            } else {
                $query->where('id', '!=', $request->session()->get('user_device'));
            }
            $current = $id === $request->session()->get('user_device');
            $query->update(['revoked_at' => now(), 'remember_hash' => null]);
            if ($current) {
                $this->end($request);
            }

            return $current;
        });
    }

    private function device(string $agent): string
    {
        $browser = 'Browser';
        foreach (['Edg/' => 'Edge', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'] as $marker => $label) {
            if (str_contains($agent, $marker)) {
                $browser = $label;
                break;
            }
        }
        $platform = 'Unknown device';
        foreach (['Android' => 'Android', 'iPhone' => 'iOS', 'iPad' => 'iOS', 'Windows' => 'Windows', 'Mac' => 'macOS', 'Linux' => 'Linux'] as $marker => $label) {
            if (str_contains($agent, $marker)) {
                $platform = $label;
                break;
            }
        }

        return $browser.' · '.$platform;
    }
}
