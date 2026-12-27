<?php

namespace App\Services\Account;

use App\Models\Account\User;
use App\Models\Social\UserFollow;
use App\Models\Tracking\Tracker;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SocialBlocks
{
    public function __construct(private SocialRelationshipLocks $locks) {}

    public function between(int $first, int $second): bool
    {
        return DB::table('blocks')->where(['blocker_id' => $first, 'blocked_id' => $second])
            ->orWhere(fn (Builder $reverse) => $reverse->where(['blocker_id' => $second, 'blocked_id' => $first]))
            ->exists();
    }

    public function blockedIds(int $viewer): Builder
    {
        return DB::table('blocks')->select('blocked_id')->where('blocker_id', $viewer)
            ->union(DB::table('blocks')->select('blocker_id')->where('blocked_id', $viewer));
    }

    public function change(User $actor, int $targetId, bool $block): void
    {
        $this->locks->withinPair($actor, $targetId, function (User $actor, User $target) use ($block) {
            $pair = ['blocker_id' => $actor->id, 'blocked_id' => $target->id];
            if (! $block) {
                DB::table('blocks')->where($pair)->delete();

                return;
            }

            DB::table('blocks')->insertOrIgnore($pair + ['created_at' => now(), 'updated_at' => now()]);
            UserFollow::where(['follower_id' => $actor->id, 'following_id' => $target->id])
                ->orWhere(fn ($reverse) => $reverse->where(['follower_id' => $target->id, 'following_id' => $actor->id]))
                ->delete();

            $this->removeTrackerFollows($actor->id, $target->id);
            $this->removeTrackerFollows($target->id, $actor->id);
        });
    }

    private function removeTrackerFollows(int $follower, int $owner): void
    {
        DB::table('tracker_follows')->where('user_id', $follower)
            ->whereIn('tracker_id', Tracker::where('user_id', $owner)->select('id'))->delete();
    }
}
