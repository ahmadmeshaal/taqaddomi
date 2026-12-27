<?php

namespace App\Services\Account;

use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Social\UserFollow;
use App\Policies\SocialRelationshipPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class UserRelationships
{
    public function __construct(
        private SocialRelationshipLocks $locks,
        private SocialRelationshipPolicy $policy,
        private SocialBlocks $blocks,
    ) {}

    public function state(User $actor, User $target): ?string
    {
        return $this->edge($actor, $target)->value('status');
    }

    public function change(User $actor, int $targetId, string $operation): ?string
    {
        return $this->locks->withinPair($actor, $targetId, function (User $actor, User $target) use ($operation) {
            $outgoing = $this->edge($actor, $target);
            $incoming = $this->edge($target, $actor);

            if (in_array($operation, ['follow', 'accept'], true)) {
                abort_unless($this->policy->followUser($actor, $target), 404);
            }

            match ($operation) {
                'follow' => $this->follow($actor, $target),
                'accept' => $incoming->pending()->update(['status' => 'accepted', 'accepted_at' => now()]),
                'reject' => $incoming->pending()->delete(),
                'remove' => $incoming->accepted()->delete(),
                'cancel' => $outgoing->pending()->delete(),
                'unfollow' => $outgoing->accepted()->delete(),
                default => abort(404),
            };

            return $operation === 'follow' ? $this->state($actor, $target) : null;
        });
    }

    public function people(User $subject, string $section, ?User $viewer = null): Builder
    {
        $edges = match ($section) {
            'followers' => $subject->followerRelationships()->accepted()->select('follower_id'),
            'following' => $subject->followingRelationships()->accepted()->select('following_id'),
            'incoming' => $subject->followerRelationships()->pending()->select('follower_id'),
            'outgoing' => $subject->followingRelationships()->pending()->select('following_id'),
        };

        $query = User::whereIn('id', $edges)->whereNotIn('id', $this->blocks->blockedIds($subject->id))
            ->whereNull('deactivated_at')->whereNull('deletion_requested_at')
            ->where(function (Builder $eligible) {
                $eligible->active();
                foreach (['suspended' => AccountAccess::SUSPENSION, 'banned' => AccountAccess::BAN] as $status => $action) {
                    // AccountAccess allows a cleared restriction when its historical action exists.
                    $eligible->orWhere(fn (Builder $cleared) => $cleared->where('account_status', $status)
                        ->whereIn('id', ModerationAction::where('target_type', 'user')->where('action_type', $action)->select('target_id')));
                }
            })
            ->whereNotIn('id', app(AccountAccess::class)->effectiveActions()->select('target_id'))
            ->verified()->where('email_verified_at', '<=', now())->whereNotNull('date_of_birth');

        if ($viewer?->id !== $subject->id) {
            $query->publicAccounts()->whereDate('date_of_birth', '<=', today()->subYears(18));
            if ($viewer) {
                $query->whereNotIn('id', $this->blocks->blockedIds($viewer->id));
            }
        }

        return $query;
    }

    /** Called while holding the account lock during voluntary lifecycle changes. */
    public function clearLocked(User $user): void
    {
        UserFollow::where('follower_id', $user->id)->orWhere('following_id', $user->id)->delete();
        DB::table('tracker_follows')->where('user_id', $user->id)
            ->orWhereIn('tracker_id', $user->trackers()->select('trackers.id'))->delete();
    }

    private function edge(User $actor, User $target): Builder
    {
        return UserFollow::where(['follower_id' => $actor->id, 'following_id' => $target->id]);
    }

    private function follow(User $actor, User $target): void
    {
        // Every relationship involving a minor requires recipient approval.
        $direct = $actor->isAdult() && app(UserProfiles::class)->publiclyVisible($target, $actor);
        if (! $this->edge($actor, $target)->exists()) {
            UserFollow::forceCreate([
                'follower_id' => $actor->id, 'following_id' => $target->id,
                'status' => $direct ? 'accepted' : 'pending', 'accepted_at' => $direct ? now() : null,
            ]);
        }
    }
}
