<?php

namespace App\Services\Admin;

use App\Models\Admin\Admin;
use App\Policies\Admin\AdminSessionPolicy;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Session\Store;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdminSessionService
{
    public const IDLE_MINUTES = 30;

    public const REAUTH_SECONDS = 300;

    public static function metadata(Store $session, int $adminId): array
    {
        return [
            'authenticated_at' => self::databaseTime($session->get('admin_authenticated_at')),
            'expires_at' => self::databaseTime($session->get('admin_expires_at')),
            'auth_version' => $session->get('admin_auth_version'),
            'session_ref' => hash_hmac('sha256', $adminId.':'.$session->getId(), app('encrypter')->getKey()),
        ];
    }

    public function initializeLegacyMetadata(Request $request): void
    {
        $actor = $request->user('admin');
        $session = $request->session();
        DB::table('admin_sessions')->where('id', $session->getId())->where('user_id', $actor->id)
            ->whereNull('revoked_at')->whereNull('auth_version')->update(self::metadata($session, $actor->id));
    }

    public function list(Request $request, int $perPage, int $page): array
    {
        $this->initializeLegacyMetadata($request);

        return $this->listFor($request->user('admin'), $perPage, $page, $request->session()->getId());
    }

    public function listFor(Admin $admin, int $perPage, int $page, ?string $currentId = null): array
    {
        $sessions = $this->active($admin)->orderByDesc('last_activity')->orderBy('session_ref')
            ->paginate($perPage, ['id', 'session_ref', 'ip_address', 'user_agent', 'authenticated_at', 'last_activity', 'expires_at'], 'page', $page);

        return [
            'items' => $sessions->getCollection()->map(fn (object $session) => [
                'session_ref' => $session->session_ref,
                'is_current' => $currentId !== null && $session->id === $currentId,
                'device' => $this->device($session->user_agent ?? ''),
                'ip_address' => $session->ip_address,
                'authenticated_at' => Carbon::parse($session->authenticated_at, 'UTC')->toIso8601String(),
                'last_active_at' => Carbon::createFromTimestampUTC((int) $session->last_activity)->toIso8601String(),
                'expires_at' => Carbon::parse($session->expires_at, 'UTC')->toIso8601String(),
            ])->all(),
            'pagination' => [
                'current_page' => $sessions->currentPage(), 'per_page' => $sessions->perPage(),
                'total' => $sessions->total(), 'last_page' => $sessions->lastPage(),
            ],
        ];
    }

    public function revokeFor(Request $request, Admin $target, string $reference): void
    {
        DB::transaction(function () use ($request, $target, $reference) {
            $actor = $this->lockCurrentActor($request);
            $locked = Admin::query()->lockForUpdate()->findOrFail($target->id);
            abort_unless($actor->isSuperAdmin() && $locked->isAdmin(), 403);
            $session = $this->active($locked)->where('session_ref', $reference)->lockForUpdate()->first(['id']);
            abort_unless($session, 404);
            $this->consumeReauthentication($request);
            $this->active($locked)->where('id', $session->id)->update(self::revokedValues());
            AdminSecurityEvents::mutation($request, $actor, 'admin_session_revoked', 'admin.session_revoked', $locked, [
                'revoked_sessions_count' => 1,
            ]);
        });
    }

    public function revokeAllFor(Request $request, Admin $target): int
    {
        return DB::transaction(function () use ($request, $target) {
            $actor = $this->lockCurrentActor($request);
            $locked = Admin::query()->lockForUpdate()->findOrFail($target->id);
            abort_unless($actor->isSuperAdmin() && $locked->isAdmin(), 403);
            $this->consumeReauthentication($request);
            $count = $this->active($locked, includeLegacy: true)->count();
            app(AdminAccountSecurity::class)->invalidateLocked($locked);
            AdminSecurityEvents::mutation($request, $actor, 'admin_sessions_invalidated', 'admin.all_sessions_revoked', $locked, [
                'revoked_sessions_count' => $count,
            ]);

            return $count;
        });
    }

    public function reauthenticatedAt(Request $request): ?int
    {
        $timestamp = $this->current($request)->value('reauthenticated_at');

        return $timestamp === null ? null : (int) $timestamp;
    }

    public function clearReauthentication(Request $request): void
    {
        $this->current($request)->update(['reauthenticated_at' => null]);
    }

    public function recordReauthentication(Request $request, int $timestamp): bool
    {
        $this->initializeLegacyMetadata($request);

        return $this->current($request)->update(['reauthenticated_at' => $timestamp]) === 1;
    }

    public function hasRecentReauthentication(Request $request): bool
    {
        return $this->recent($request)->exists();
    }

    public function consumeReauthentication(Request $request): void
    {
        if ($this->recent($request)->update(['reauthenticated_at' => null]) !== 1) {
            $this->rejectReauthentication($request);
        }
    }

    public function rejection(string $code, string $message, int $status): never
    {
        throw new HttpResponseException(response()->json(['success' => false, 'message' => $message, 'code' => $code], $status));
    }

    public function rejectReauthentication(Request $request): never
    {
        AdminSecurityEvents::denied('admin_reauth_required', $request);
        $this->rejection('REAUTHENTICATION_REQUIRED', 'Recent reauthentication is required.', 403);
    }

    public function revoke(Request $request, string $reference): void
    {
        DB::transaction(function () use ($request, $reference) {
            $actor = $this->lockCurrentActor($request);
            $this->initializeLegacyMetadata($request);
            $target = $this->active($actor)->where('session_ref', $reference)->lockForUpdate()->first(['id', 'user_id']);
            if (! $target || ! app(AdminSessionPolicy::class)->revoke($actor, $target)) {
                abort(404);
            }
            if ($target->id === $request->session()->getId()) {
                $this->rejection('CURRENT_SESSION_REVOCATION_NOT_ALLOWED', 'Use the logout endpoint to revoke the current session.', 409);
            }

            $this->consumeReauthentication($request);
            $this->active($actor)->where('id', $target->id)->update(self::revokedValues());
            AdminSecurityEvents::mutation($request, $actor, 'admin_session_revoked', 'admin.session_revoked', $actor, [
                'revoked_sessions_count' => 1,
            ]);
        });
    }

    public function revokeOthers(Request $request): int
    {
        return DB::transaction(function () use ($request) {
            $actor = $this->lockCurrentActor($request);
            $this->consumeReauthentication($request);
            $count = $this->active($actor, includeLegacy: true)->where('id', '!=', $request->session()->getId())
                ->update(self::revokedValues());
            AdminSecurityEvents::mutation($request, $actor, 'admin_other_sessions_revoked', 'admin.other_sessions_revoked', $actor, [
                'revoked_sessions_count' => $count,
            ]);

            return $count;
        });
    }

    public function lockCurrentActor(Request $request): Admin
    {
        $actor = Admin::query()->lockForUpdate()->find($request->user('admin')->id);
        if (! $actor || ! $actor->isActive() || $actor->recovery_required || ! AdminAuthorizationService::supportsRole($actor->role)
            || $actor->auth_version !== $request->session()->get('admin_auth_version')) {
            abort(401);
        }

        return $actor;
    }

    public static function revokedValues(): array
    {
        return ['revoked_at' => now()->timestamp, 'reauthenticated_at' => null, 'payload' => ''];
    }

    private function active(Admin $admin, bool $includeLegacy = false): Builder
    {
        return DB::table('admin_sessions')->where('user_id', $admin->id)->whereNull('revoked_at')
            ->where('last_activity', '>=', now()->subMinutes(self::IDLE_MINUTES)->timestamp)
            ->where(function (Builder $scope) use ($admin, $includeLegacy) {
                $scope->where(fn (Builder $known) => $known->where('auth_version', $admin->auth_version)
                    ->whereNotNull('session_ref')->whereNotNull('authenticated_at')
                    ->where('expires_at', '>', self::databaseTime(now()->timestamp)));
                if ($includeLegacy) {
                    $scope->orWhereNull('auth_version');
                }
            });
    }

    private function current(Request $request): Builder
    {
        return $this->active($request->user('admin'))->where('id', $request->session()->getId())
            ->where('auth_version', $request->session()->get('admin_auth_version'));
    }

    private function recent(Request $request): Builder
    {
        $now = now()->timestamp;

        return $this->current($request)->where('reauthenticated_at', '>', $now - self::REAUTH_SECONDS)
            ->where('reauthenticated_at', '<=', $now);
    }

    private static function databaseTime(int $timestamp): string
    {
        return Carbon::createFromTimestampUTC($timestamp)->toDateTimeString();
    }

    private function device(string $agent): array
    {
        return [
            'browser' => match (true) {
                preg_match('~\bEdg(?:A|iOS)?/~i', $agent) === 1 => 'Edge',
                preg_match('~\b(?:Firefox|FxiOS)/~i', $agent) === 1 => 'Firefox',
                preg_match('~\b(?:Chrome|CriOS)/~i', $agent) === 1 => 'Chrome',
                str_contains($agent, 'Version/') && str_contains($agent, 'Safari/') => 'Safari',
                default => null,
            },
            'platform' => match (true) {
                str_contains($agent, 'Android') => 'Android',
                preg_match('~\b(?:iPhone|iPad|iPod)\b~', $agent) === 1 => 'iOS',
                str_contains($agent, 'Windows NT') => 'Windows',
                str_contains($agent, 'Macintosh') => 'macOS',
                str_contains($agent, 'Linux') => 'Linux',
                default => null,
            },
        ];
    }
}
