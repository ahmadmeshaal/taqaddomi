<?php

namespace App\Services\Account;

use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class AccountAccess
{
    public const SUSPENSION = 'suspend_account';

    public const BAN = 'ban_account';

    public function actions(User $user): Builder
    {
        return ModerationAction::query()->where('target_type', $user->getMorphClass())->where('target_id', $user->id);
    }

    public function effectiveActions(): Builder
    {
        return ModerationAction::query()->where('target_type', 'user')
            ->whereIn('action_type', [self::SUSPENSION, self::BAN])->whereNull('revoked_at')->effectiveAt(now());
    }

    public function effectiveRestriction(User $user): ?ModerationAction
    {
        return $this->effectiveActions()->where('target_id', $user->id)
            ->orderByRaw("CASE WHEN action_type = 'ban_account' THEN 0 ELSE 1 END")
            ->orderByDesc('ends_at')->orderByDesc('id')->first();
    }

    public function voluntaryStatus(User $user): ?string
    {
        return match (true) {
            $user->account_status === 'pending_deletion', $user->deletion_requested_at !== null => 'pending_deletion',
            $user->account_status === 'deactivated', $user->deactivated_at !== null => 'deactivated',
            default => null,
        };
    }

    public function status(User $user): string
    {
        if ($voluntary = $this->voluntaryStatus($user)) {
            return $voluntary;
        }
        if (! in_array($user->account_status, ['active', 'suspended', 'banned'], true)) {
            return $user->account_status;
        }
        $restriction = $this->effectiveRestriction($user);
        if ($restriction?->action_type === self::BAN) {
            return 'banned';
        }

        // A legacy stored restriction without a corresponding action requires manual reconciliation.
        $storedType = match ($user->account_status) {
            'banned' => self::BAN,
            'suspended' => self::SUSPENSION,
            default => null,
        };
        if ($storedType && ! $this->actions($user)->where('action_type', $storedType)->exists()) {
            return $user->account_status;
        }

        return $restriction ? 'suspended' : 'active';
    }

    public function permits(User $user, ?int $sessionVersion = null): bool
    {
        return $this->status($user) === 'active'
            && ($sessionVersion === null || $sessionVersion === (int) $user->auth_version);
    }

    /** Filter account lists before pagination using the same effective access rules. */
    public function restrictToPermitted(Builder $query): Builder
    {
        return $query->whereNull('deactivated_at')->whereNull('deletion_requested_at')
            ->where(function (Builder $eligible) {
                $eligible->active();
                foreach (['suspended' => self::SUSPENSION, 'banned' => self::BAN] as $status => $action) {
                    // Stored restrictions without a historical action still require reconciliation.
                    $eligible->orWhere(fn (Builder $cleared) => $cleared->where('account_status', $status)
                        ->whereIn('id', ModerationAction::where('target_type', 'user')->where('action_type', $action)->select('target_id')));
                }
            })
            ->whereNotIn('id', $this->effectiveActions()->select('target_id'));
    }

    // The caller holds the user row lock and persists this change with the moderation transaction.
    public function invalidateLocked(User $user): array
    {
        $user->forceFill(['auth_version' => $user->auth_version + 1, 'remember_token' => null])->save();
        $sessions = DB::table('sessions')->where('user_id', $user->id)->delete();
        DB::table('user_auth_devices')->where('user_id', $user->id)->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'remember_hash' => null]);
        $tokens = PersonalAccessToken::query()->whereIn('tokenable_type', [$user->getMorphClass(), $user::class])
            ->where('tokenable_id', $user->id)->delete();

        return ['sessions_revoked' => $sessions, 'tokens_revoked' => $tokens];
    }
}
