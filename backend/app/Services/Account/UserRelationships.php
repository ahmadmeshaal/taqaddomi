<?php

namespace App\Services\Account;

use App\Models\Account\User;
use App\Models\Social\UserFollow;
use App\Policies\SocialRelationshipPolicy;
use Illuminate\Database\Eloquent\Builder;

class UserRelationships
{
    public function __construct(
        private SocialRelationshipLocks $locks,
        private SocialRelationshipPolicy $policy,
        private SocialBlocks $blocks,
        private UserNotifications $notifications,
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
                'accept' => $this->accept($actor, $target, $incoming),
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

        $query = app(AccountAccess::class)->restrictToPermitted(User::query())
            ->whereIn('id', $edges)->whereNotIn('id', $this->blocks->blockedIds($subject->id))
            ->verified()->where('email_verified_at', '<=', now())->whereNotNull('date_of_birth');

        if ($viewer?->id !== $subject->id) {
            $query->publicAccounts()->whereDate('date_of_birth', '<=', today()->subYears(18));
            if ($viewer) {
                $query->whereNotIn('id', $this->blocks->blockedIds($viewer->id));
            }
        }

        return $query;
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
            $edge = UserFollow::forceCreate([
                'follower_id' => $actor->id, 'following_id' => $target->id,
                'status' => $direct ? 'accepted' : 'pending', 'accepted_at' => $direct ? now() : null,
            ]);
            $this->notifications->follow($actor, $target, $edge, $direct ? UserNotifications::FOLLOW : UserNotifications::REQUEST);
        }
    }

    private function accept(User $actor, User $requester, Builder $incoming): void
    {
        $edge = $incoming->pending()->first();
        if ($edge) {
            $edge->forceFill(['status' => 'accepted', 'accepted_at' => now()])->save();
            $this->notifications->follow($actor, $requester, $edge, UserNotifications::APPROVAL);
        }
    }
}
